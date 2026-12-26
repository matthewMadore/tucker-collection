<?php

namespace App\Services;

use App\Enums\PipelineRunStatus;
use App\Enums\PipelineRunTrigger;
use App\Models\PipelineRun;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Asks the analytics pipeline to run: adds a requested row to
 * pipeline_runs and wakes the worker (NOTIFY analytics_run; the worker
 * also checks every minute in case it missed it). The hourly schedule and
 * the admin's button both come through here, so there's one way to start
 * a run.
 */
class PipelineRunRequester
{
    public const string CHANNEL = 'analytics_run';

    /**
     * @return ?PipelineRun the new request, or null when a run is already
     *                      requested or running (it covers this request too)
     */
    public function request(PipelineRunTrigger $trigger, ?User $requestedBy = null): ?PipelineRun
    {
        try {
            return DB::transaction(function () use ($trigger, $requestedBy): ?PipelineRun {
                if (PipelineRun::active()->exists()) {
                    return null;
                }

                $run = PipelineRun::create([
                    'trigger' => $trigger,
                    'requested_by_user_id' => $requestedBy?->id,
                    'status' => PipelineRunStatus::Requested,
                    'requested_at' => now(),
                ]);

                // Delivered when the transaction commits.
                DB::statement('notify '.self::CHANNEL);

                return $run;
            });
        } catch (UniqueConstraintViolationException) {
            // Another request won the race (the one-active index).
            return null;
        }
    }
}
