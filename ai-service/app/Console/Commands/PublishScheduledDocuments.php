<?php

namespace App\Console\Commands;

use App\Assistant\Knowledge\KnowledgeIndexer;
use App\Models\AdminActivity;
use App\Models\Document;
use Illuminate\Console\Command;

/**
 * Publishes drafts whose publish date has arrived, and retires the document
 * each one replaces. Runs every five minutes from the scheduler.
 */
class PublishScheduledDocuments extends Command
{
    protected $signature = 'assistant:publish-scheduled';

    protected $description = 'Publish knowledge documents whose publish date has arrived';

    public function handle(KnowledgeIndexer $indexer): int
    {
        $due = Document::query()->where('status', 'draft')->whereNotNull('publish_at')->where('publish_at', '<=', now())->get();
        foreach ($due as $doc) {
            $doc->forceFill(['status' => 'live'])->save();
            $indexer->syncStatus('document', $doc->id, 'live', $doc->audience);
            if ($doc->replaces_id) {
                Document::query()->whereKey($doc->replaces_id)->update(['status' => 'retired']);
                $indexer->syncStatus('document', $doc->replaces_id, 'retired', $doc->audience);
            }
            AdminActivity::record('document.auto_published', $doc);
            $this->line("Published: {$doc->title}");
        }

        return self::SUCCESS;
    }
}
