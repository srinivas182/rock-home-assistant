<?php

namespace App\Observers;

use App\Assistant\Knowledge\KnowledgeIndexer;
use App\Jobs\IndexKnowledgeSource;
use App\Models\AdminActivity;
use App\Models\Correction;
use App\Models\Document;
use App\Models\Faq;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps the search index in step with documents, FAQs and corrections, and
 * logs who changed what.
 */
class KnowledgeObserver
{
    public function __construct(private readonly KnowledgeIndexer $indexer) {}

    public function saved(Model $model): void
    {
        $type = $this->type($model);
        $contentChanged = $model->wasRecentlyCreated || $model->wasChanged(
            $model instanceof Document ? ['file_path'] : ['question', 'answer']
        );

        if ($contentChanged) {
            IndexKnowledgeSource::dispatch($type, $model->getKey())->afterCommit();
        } elseif ($model->wasChanged(['status', 'audience'])) {
            $this->indexer->syncStatus($type, $model->getKey(), (string) $model->status, (string) $model->audience);
        }

        if ($model instanceof Document && $model->wasChanged('status') && $model->status === 'live' && $model->replaces_id) {
            Document::query()->whereKey($model->replaces_id)->where('status', 'live')->update(['status' => 'retired']);
            $this->indexer->syncStatus('document', $model->replaces_id, 'retired', $model->audience);
        }

        if (auth()->check()) {
            AdminActivity::record($type.($model->wasRecentlyCreated ? '.created' : '.updated'), $model,
                array_intersect_key($model->getChanges(), array_flip(['title', 'status', 'audience', 'question', 'review_by', 'publish_at'])));
        }
    }

    public function deleted(Model $model): void
    {
        $this->indexer->remove($this->type($model), $model->getKey());
        if (auth()->check()) {
            AdminActivity::record($this->type($model).'.deleted', $model);
        }
    }

    private function type(Model $model): string
    {
        return match (true) {
            $model instanceof Document => 'document',
            $model instanceof Faq => 'faq',
            $model instanceof Correction => 'correction',
        };
    }
}
