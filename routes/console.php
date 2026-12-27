<?php

declare(strict_types=1);

use App\Models\ChatQuestion;
use Illuminate\Support\Facades\Schedule;

Schedule::command('app:release-expired-holds')->everyMinute()->withoutOverlapping();

// Chat questions are kept 90 days (ChatQuestion::prunable).
Schedule::command('model:prune', ['--model' => [ChatQuestion::class]])->daily();

// The Stats page: the analytics pipeline's worker runs when asked.
Schedule::command('app:request-analytics-run')->hourly();
