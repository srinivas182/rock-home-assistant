<?php

namespace App\Assistant\Knowledge;

use Illuminate\Support\Facades\DB;

/**
 * Stores and searches chunk vectors.
 *
 * MariaDB 11.7+ uses the native VECTOR column and VEC_DISTANCE_COSINE.
 * Other drivers (tests, local SQLite) store JSON and compare in PHP, which
 * is fine for a few thousand passages.
 */
class VectorStore
{
    public function native(): bool
    {
        static $native = null;
        if ($native !== null) {
            return $native;
        }
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return $native = false;
        }
        $type = DB::selectOne("SELECT DATA_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_chunks' AND COLUMN_NAME = 'embedding'");

        return $native = strtolower((string) ($type->t ?? '')) === 'vector';
    }

    public function put(int $chunkId, array $vector): void
    {
        $json = json_encode(array_values($vector));
        if ($this->native()) {
            DB::update('UPDATE knowledge_chunks SET embedding = VEC_FromText(?) WHERE id = ?', [$json, $chunkId]);
        } else {
            DB::table('knowledge_chunks')->where('id', $chunkId)->update(['embedding' => $json]);
        }
    }

    /**
     * @param  string[]  $audiences
     * @return array<int, array{id:int, score:float}>
     */
    public function search(array $vector, array $audiences, int $k, bool $includeDrafts = false): array
    {
        $statuses = $includeDrafts ? ['live', 'draft'] : ['live'];
        if ($this->native()) {
            $placeholders = implode(',', array_fill(0, count($audiences), '?'));
            $statusPlaceholders = implode(',', array_fill(0, count($statuses), '?'));
            $rows = DB::select(
                "SELECT id, VEC_DISTANCE_COSINE(embedding, VEC_FromText(?)) AS d FROM knowledge_chunks
                 WHERE status IN ({$statusPlaceholders}) AND embedding IS NOT NULL AND audience IN ({$placeholders})
                 ORDER BY d LIMIT ?",
                array_merge([json_encode(array_values($vector))], $statuses, $audiences, [$k])
            );

            return array_map(fn ($r) => ['id' => (int) $r->id, 'score' => 1 - (float) $r->d], $rows);
        }

        $scored = [];
        DB::table('knowledge_chunks')->whereIn('status', $statuses)->whereIn('audience', $audiences)
            ->whereNotNull('embedding')->select(['id', 'embedding'])->orderBy('id')
            ->chunk(500, function ($rows) use (&$scored, $vector) {
                foreach ($rows as $row) {
                    $other = json_decode($row->embedding, true);
                    if (is_array($other)) {
                        $scored[] = ['id' => (int) $row->id, 'score' => self::cosine($vector, $other)];
                    }
                }
            });
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($scored, 0, $k);
    }

    public static function cosine(array $a, array $b): float
    {
        $dot = $na = $nb = 0.0;
        $n = min(count($a), count($b));
        for ($i = 0; $i < $n; $i++) {
            $dot += $a[$i] * $b[$i];
            $na += $a[$i] ** 2;
            $nb += $b[$i] ** 2;
        }

        return $na > 0 && $nb > 0 ? $dot / (sqrt($na) * sqrt($nb)) : 0.0;
    }
}
