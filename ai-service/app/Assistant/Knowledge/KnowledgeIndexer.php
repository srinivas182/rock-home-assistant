<?php

namespace App\Assistant\Knowledge;

use App\Models\Correction;
use App\Models\Document;
use App\Models\Faq;
use App\Models\KnowledgeChunk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Turns documents, FAQs and corrections into searchable passages.
 * Re-indexing replaces a source's passages in one transaction.
 */
class KnowledgeIndexer
{
    public function __construct(
        private readonly TextExtractor $extractor,
        private readonly Chunker $chunker,
        private readonly EmbeddingClient $embeddings,
        private readonly VectorStore $vectors,
    ) {}

    public function indexDocument(Document $document): void
    {
        try {
            $path = Storage::disk(config('assistant.knowledge.disk'))->path($document->file_path);
            $pages = $this->extractor->extract($path, $document->source_type);
            $chunks = $this->chunker->chunk($pages);
            $this->replace('document', $document->id, $document->audience, $this->chunkStatus($document->status), $chunks);
            $document->forceFill([
                'pages' => $document->source_type === 'pdf' ? count($pages) : null,
                'chunk_count' => count($chunks),
                'error' => null,
            ])->save();
        } catch (Throwable $e) {
            report($e);
            $document->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)])->save();
        }
    }

    public function indexFaq(Faq $faq): void
    {
        $this->replace('faq', $faq->id, $faq->audience, self::passageStatus((string) $faq->status), [[
            'page' => null,
            'heading' => mb_substr($faq->question, 0, 200),
            'content' => "Question: {$faq->question}\nAnswer: {$faq->answer}",
        ]]);
    }

    public function indexCorrection(Correction $correction): void
    {
        $this->replace('correction', $correction->id, $correction->audience, self::passageStatus((string) $correction->status), [[
            'page' => null,
            'heading' => mb_substr($correction->question, 0, 200),
            'content' => "Question: {$correction->question}\nApproved answer: {$correction->answer}",
        ]]);
    }

    /** Keep passage visibility in step with the source's status and audience. */
    public function syncStatus(string $sourceType, int $sourceId, string $status, string $audience): void
    {
        KnowledgeChunk::query()->where('source_type', $sourceType)->where('source_id', $sourceId)
            ->update(['status' => self::passageStatus($status), 'audience' => $audience]);
    }

    public function remove(string $sourceType, int $sourceId): void
    {
        KnowledgeChunk::query()->where('source_type', $sourceType)->where('source_id', $sourceId)->delete();
    }

    private function replace(string $type, int $id, string $audience, string $status, array $chunks): void
    {
        $created = [];
        DB::transaction(function () use ($type, $id, $audience, $status, $chunks, &$created) {
            $this->remove($type, $id);
            foreach ($chunks as $i => $chunk) {
                $created[] = KnowledgeChunk::query()->create([
                    'source_type' => $type,
                    'source_id' => $id,
                    'audience' => $audience,
                    'status' => $status,
                    'chunk_index' => $i,
                    'page' => $chunk['page'],
                    'heading' => $chunk['heading'],
                    'content' => $chunk['content'],
                ]);
            }
        });

        if ($this->embeddings->enabled() && $created !== []) {
            $vectors = $this->embeddings->embed(array_map(fn ($c) => ($c->heading ? $c->heading."\n" : '').$c->content, $created));
            foreach ($created as $i => $chunk) {
                if (isset($vectors[$i])) {
                    $this->vectors->put($chunk->id, $vectors[$i]);
                }
            }
        }
    }

    private function chunkStatus(string $documentStatus): string
    {
        return self::passageStatus($documentStatus);
    }

    /** live and retired carry over; anything else (draft, processing, failed) is a draft passage. */
    public static function passageStatus(string $sourceStatus): string
    {
        return in_array($sourceStatus, ['live', 'retired'], true) ? $sourceStatus : 'draft';
    }
}
