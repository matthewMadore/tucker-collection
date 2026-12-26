<?php

namespace App\Models;

use App\Enums\PipelineRunStatus;
use App\Enums\PipelineRunTrigger;
use Carbon\CarbonImmutable;
use Database\Factories\PipelineRunFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A request to run the analytics pipeline, and how it went. The store
 * creates requests (PipelineRunRequester); the pipeline's worker claims
 * them and records the outcome.
 *
 * @property PipelineRunTrigger $trigger
 * @property PipelineRunStatus $status
 * @property CarbonImmutable $requested_at
 * @property ?CarbonImmutable $started_at
 * @property ?CarbonImmutable $finished_at
 *
 * @method static Builder<static> active() runs requested or running (the #[Scope] below; this line is for editors)
 */
class PipelineRun extends Model
{
    /** @use HasFactory<PipelineRunFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'trigger', 'requested_by_user_id', 'status', 'requested_at', 'started_at', 'finished_at',
        'watermark_from', 'watermark_to', 'events_read', 'events_loaded', 'failed_check', 'error',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger' => PipelineRunTrigger::class,
            'status' => PipelineRunStatus::class,
            'requested_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * Runs waiting for the worker or being worked on.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn('status', PipelineRunStatus::active());
    }
}
