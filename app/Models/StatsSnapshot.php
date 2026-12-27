<?php

declare(strict_types=1);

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
 * The payload is the pipeline's JSON (analytics/.../snapshot_builder.py),
 * passed to the Stats page as is; the contract is checked by the
 * pipeline's tests and resources/js/types/stats-contract.ts:
 *
 * @property array{
 *     schema_version: int,
 *     period_days: int,
 *     period_start: string,
 *     period_end: string,
 *     totals: array{visitors: int, visits: int, page_views: int, pages_per_visit: float|null},
 *     orders: int,
 *     daily: list<array{date: string, page_views: int, visitors: int}>,
 *     funnel: list<array{step: string, visitors: int}>,
 *     pieces: list<array{piece_id: int, name: string, series: string|null, views: int, visitors: int, photo_opens: int, asks: int, messages: int, sold: bool, browse_rate: float|null, ask_rate: float|null}>,
 *     series: list<array{name: string, views: int, visitors: int}>,
 *     filters: list<array{label: string, uses: int}>,
 *     referrers: list<array{source: string, visits: int}>,
 *     devices: list<array{device: string, visitors: int, share: float}>,
 *     cover_candidates: list<array{piece_id: int, name: string, position: int, share: float, photo_opens: int}>,
 * } $payload
 * @property CarbonImmutable $published_at
 */
final class StatsSnapshot extends Model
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
