<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('app:release-expired-holds')->everyMinute()->withoutOverlapping();

// The Stats page: the analytics pipeline's worker runs when asked.
Schedule::command('app:request-analytics-run')->hourly();
