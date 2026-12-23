<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('assistant:publish-scheduled')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('assistant:prune')->dailyAt('03:15')->withoutOverlapping();
