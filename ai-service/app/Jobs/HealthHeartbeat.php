<?php

namespace App\Jobs;

use App\Assistant\Health\HealthChecker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Dispatched by the scheduler; when a queue worker runs it, the health check
 * knows background jobs are being processed.
 */
class HealthHeartbeat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(): void
    {
        Cache::put(HealthChecker::QUEUE_KEY, time(), now()->addDay());
    }
}
