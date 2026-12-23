<?php

namespace App\Assistant\Knowledge;

use App\Models\Correction;
use App\Models\Document;
use App\Models\Faq;
use App\Models\KnowledgeChunk;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Finds the passages that best answer a question, limited to the audiences
 * the person may read. Corrections written by admins rank first, then vector
 * matches, then keyword matches as a fallback.
 */
class KnowledgeSearch
{
    public function __construct(
        private readonly EmbeddingClient $embeddings,
        private readonly VectorStore $vectors,
    ) {}

    /**
     * @param  string[]  $audiences
     * @return array<int, array{id:int, source:string, title:string, page:int|null, heading:string|null, content:string, score:float}>
     */
    public function search(string $query, array $audiences, int $k = 6, bool $includeDrafts = false): array
    {
        $scores = [];

        if ($this->embeddings->enabled()) {
            try {
                $vector = $this->embeddings->embed([$query], 'query')[0] ?? null;
                if ($vector) {
                    foreach ($this->vectors->search($vector, $audiences, $k * 2, $includeDrafts) as $hit) {
                        $scores[$hit['id']] = max($scores[$hit['id']] ?? 0, $hit['score']);
                    }
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        foreach ($this->keywordSearch($query, $audiences, $k * 2, $includeDrafts) as $id => $score) {
            $scores[$id] = max($scores[$id] ?? 0, $score);
        }

        if ($scores === []) {
            return [];
        }

        $chunks = KnowledgeChunk::query()->whereIn('id', array_keys($scores))->get()->keyBy('id');
        $results = [];
        foreach ($scores as $id => $score) {
            $chunk = $chunks[$id] ?? null;
            if (! $chunk) {
                continue;
            }
            $boost = $chunk->source_type === 'correction' ? 0.15 : 0.0;
            $results[] = [
                'id' => $chunk->id,
                'source' => $chunk->source_type,
                'source_id' => $chunk->source_id,
                'title' => $this->titleFor($chunk),
                'page' => $chunk->page,
                'heading' => $chunk->heading,
                'content' => $chunk->content,
                'score' => round($score + $boost, 4),
            ];
        }
        usort($results, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($results, 0, $k);
    }

    /**
     * @return array<int, float> chunk id => score in 0..1
     */
    private function keywordSearch(string $query, array $audiences, int $limit, bool $includeDrafts = false): array
    {
        $terms = array_values(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query)) ?: [],
            fn ($t) => mb_strlen($t) >= 3 && ! in_array($t, ['the', 'and', 'for', 'how', 'what', 'does', 'are', 'you', 'can', 'with', 'this', 'that', 'when', 'where', 'who', 'why', 'which', 'our', 'your', 'have', 'has', 'about'], true)
        ));
        if ($terms === []) {
            return [];
        }

        $base = KnowledgeChunk::query()->whereIn('status', $includeDrafts ? ['live', 'draft'] : ['live'])->whereIn('audience', $audiences);

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $rows = (clone $base)
                ->selectRaw('id, MATCH(content) AGAINST (? IN NATURAL LANGUAGE MODE) AS s', [implode(' ', $terms)])
                ->whereRaw('MATCH(content) AGAINST (? IN NATURAL LANGUAGE MODE)', [implode(' ', $terms)])
                ->orderByDesc('s')->limit($limit)->get();
            $max = max(1e-6, (float) ($rows->max('s') ?? 1));

            return $rows->mapWithKeys(fn ($r) => [$r->id => 0.5 * ((float) $r->s / $max)])->all();
        }

        $rows = (clone $base)->where(function ($q) use ($terms) {
            foreach ($terms as $t) {
                $q->orWhere('content', 'like', '%'.$t.'%');
            }
        })->limit(200)->get(['id', 'content']);

        $scored = [];
        foreach ($rows as $row) {
            $text = mb_strtolower($row->content);
            $hits = count(array_filter($terms, fn ($t) => str_contains($text, $t)));
            $scored[$row->id] = 0.5 * $hits / count($terms);
        }
        arsort($scored);

        return array_slice($scored, 0, $limit, true);
    }

    private function titleFor(KnowledgeChunk $chunk): string
    {
        return match ($chunk->source_type) {
            'document' => (string) (Document::query()->whereKey($chunk->source_id)->value('title') ?? 'Document'),
            'faq' => 'FAQ: '.mb_strimwidth((string) Faq::query()->whereKey($chunk->source_id)->value('question'), 0, 90, '…'),
            'correction' => 'Approved answer',
            default => 'Knowledge',
        };
    }

    /** Count passage use for the "Used, 7 days" column. */
    public function recordUse(array $results): void
    {
        foreach ($results as $r) {
            match ($r['source']) {
                'document' => Document::query()->whereKey($r['source_id'])->increment('used_count'),
                'faq' => Faq::query()->whereKey($r['source_id'])->increment('used_count'),
                default => null,
            };
        }
    }
}
