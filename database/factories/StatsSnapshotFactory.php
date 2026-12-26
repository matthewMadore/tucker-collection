<?php

namespace Database\Factories;

use App\Models\PipelineRun;
use App\Models\StatsSnapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StatsSnapshot>
 */
class StatsSnapshotFactory extends Factory
{
    /**
     * Define the model's default state: a small, valid payload.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pipeline_run_id' => PipelineRun::factory(),
            'payload' => [
                'period_days' => 30,
                'totals' => ['visitors' => 3, 'visits' => 4, 'page_views' => 9, 'pages_per_visit' => 2.25],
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
