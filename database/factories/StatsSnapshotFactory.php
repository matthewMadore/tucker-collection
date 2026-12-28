<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PipelineRun;
use App\Models\StatsSnapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StatsSnapshot>
 */
final class StatsSnapshotFactory extends Factory
{
    /**
     * Define the model's default state: a small, valid payload.
     *
     * @return array<model-property<StatsSnapshot>, mixed>
     */
    public function definition(): array
    {
        return [
            'pipeline_run_id' => PipelineRun::factory(),
            'payload' => [
                'schema_version' => 1,
                'period_days' => 30,
                'period_start' => '2026-11-27',
                'period_end' => '2026-12-26',
                'totals' => ['visitors' => 3, 'visits' => 4, 'page_views' => 9, 'pages_per_visit' => 2.25],
                'orders' => 0,
                'daily' => [],
                'pieces' => [],
                'series' => [],
                'filters' => [],
                'referrers' => [],
                'devices' => [],
                'funnel' => [],
                'cover_candidates' => [],
            ],
            'published_at' => now(),
        ];
    }
}
