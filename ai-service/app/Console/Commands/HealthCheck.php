<?php

namespace App\Console\Commands;

use App\Assistant\Health\CheckResult;
use App\Assistant\Health\HealthChecker;
use Illuminate\Console\Command;

/**
 * Prints a pass/warn/fail report and exits 1 if anything failed, so it can
 * gate deployments and run from monitoring.
 */
class HealthCheck extends Command
{
    protected $signature = 'assistant:health
        {--live : Also call Claude, Voyage and RightAlly over the network}
        {--json : Print JSON instead of a table}';

    protected $description = 'Check configuration, database, views, workers and (with --live) outside services';

    public function handle(HealthChecker $checker): int
    {
        $results = $checker->run((bool) $this->option('live'));
        $failed = HealthChecker::failed($results);

        if ($this->option('json')) {
            $this->line(json_encode([
                'healthy' => ! $failed,
                'checked_at' => now()->toIso8601String(),
                'checks' => array_map(fn (CheckResult $r) => $r->toArray(), $results),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $failed ? self::FAILURE : self::SUCCESS;
        }

        $labels = [CheckResult::OK => '<fg=green>OK</>', CheckResult::WARN => '<fg=yellow>WARN</>', CheckResult::FAIL => '<fg=red>FAIL</>', CheckResult::SKIP => '<fg=gray>SKIP</>'];
        $this->table(['Check', 'Status', 'Detail'], array_map(fn (CheckResult $r) => [$r->name, $labels[$r->status], $r->detail], $results));

        if ($failed) {
            $this->error('Not healthy: fix the FAIL lines above.');

            return self::FAILURE;
        }
        $this->info($this->option('live') ? 'Healthy.' : 'Healthy. Run with --live to also check Claude, Voyage and RightAlly.');

        return self::SUCCESS;
    }
}
