<?php

namespace App\Console\Commands;

use App\Assistant\Settings\SettingsRepository;
use App\Models\Conversation;
use App\Models\Lead;
use Illuminate\Console\Command;

/**
 * Deletes conversations (and their messages and audit records) older than
 * the retention period set in the back office. Leads are kept for the
 * leads retention period. Runs daily.
 */
class PruneConversations extends Command
{
    protected $signature = 'assistant:prune';

    protected $description = 'Delete conversations and leads older than the retention period';

    public function handle(SettingsRepository $settings): int
    {
        $days = (int) $settings->get('privacy.conversation_retention_days', 365);
        $leadDays = (int) $settings->get('privacy.lead_retention_days', 730);

        $deleted = Conversation::query()->where('created_at', '<', now()->subDays(max(30, $days)))->delete();
        $leads = Lead::query()->where('created_at', '<', now()->subDays(max(30, $leadDays)))->delete();
        $this->info("Deleted {$deleted} conversations and {$leads} leads.");

        return self::SUCCESS;
    }
}
