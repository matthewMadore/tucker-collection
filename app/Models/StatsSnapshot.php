<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\StatsSnapshotFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The numbers the Stats page shows, published by one successful pipeline
 * run after its data-quality checks passed.
 *
 * @property array<string, mixed> $payload
 * @property CarbonImmutable $published_at
 */
class StatsSnapshot extends Model
{
    /** @use HasFactory<StatsSnapshotFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['pipeline_run_id', 'payload', 'published_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PipelineRun, $this>
     */
    public function pipelineRun(): BelongsTo
    {
        return $this->belongsTo(PipelineRun::class);
    }
}
