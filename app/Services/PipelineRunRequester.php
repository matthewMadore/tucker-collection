<?php

declare(strict_types=1);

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
final class PipelineRunRequester
{
    public const string CHANNEL = 'analytics_run';

    /**
     * The hourly schedule's request.
     *
     * @return ?PipelineRun the new request, or null when a run is already
     *                      requested or running (it covers this request too)
     */
    public function requestScheduled(): ?PipelineRun
    {
        return $this->submit(new PipelineRun(['trigger' => PipelineRunTrigger::Schedule]));
    }

    /**
     * An admin's "Update analytics now", recorded with who asked.
     *
     * @return ?PipelineRun the new request, or null when a run is already
     *                      requested or running (it covers this request too)
     */
    public function requestByAdmin(User $admin): ?PipelineRun
    {
        $run = new PipelineRun(['trigger' => PipelineRunTrigger::Admin]);
        $run->requestedBy()->associate($admin);

        return $this->submit($run);
    }

    /**
     * Save the request, unless a run is already requested or running.
     */
    private function submit(PipelineRun $run): ?PipelineRun
    {
        try {
            return DB::transaction(function () use ($run): ?PipelineRun {
                if (PipelineRun::active()->exists()) {
                    return null;
                }

                $run->fill(['status' => PipelineRunStatus::Requested, 'requested_at' => now()])->save();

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
