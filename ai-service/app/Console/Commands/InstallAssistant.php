<?php

namespace App\Console\Commands;

use App\Assistant\Access\AccessPolicy;
use Illuminate\Console\Command;

/**
 * First-run setup: default access rules. Safe to run again; it never
 * overwrites rules an admin has changed.
 */
class InstallAssistant extends Command
{
    protected $signature = 'assistant:install';

    protected $description = 'Seed default access rules for the assistant';

    public function handle(AccessPolicy $policy): int
    {
        $policy->seedDefaults();
        $this->info('Default access rules are in place. Review them in the back office under Access rules.');

        return self::SUCCESS;
    }
}
