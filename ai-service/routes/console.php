<?php

use App\Assistant\Health\HealthChecker;
use App\Jobs\HealthHeartbeat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Schedule::command('assistant:publish-scheduled')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('assistant:prune')->dailyAt('03:15')->withoutOverlapping();

// Heartbeats read by assistant:health.
Schedule::call(fn () => Cache::put(HealthChecker::SCHEDULER_KEY, time(), now()->addDay()))
    ->everyMinute()->name('health-scheduler-heartbeat');
Schedule::job(new HealthHeartbeat)->everyFiveMinutes()->name('health-queue-heartbeat');
