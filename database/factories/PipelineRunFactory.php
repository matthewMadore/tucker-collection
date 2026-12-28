<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PipelineRunStatus;
use App\Enums\PipelineRunTrigger;
use App\Models\PipelineRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PipelineRun>
 */
final class PipelineRunFactory extends Factory
{
    /**
     * Define the model's default state: a finished, successful run.
     *
     * @return array<model-property<PipelineRun>, mixed>
     */
    public function definition(): array
    {
        return [
            'trigger' => PipelineRunTrigger::Schedule,
            'status' => PipelineRunStatus::Succeeded,
            'requested_at' => now()->subMinutes(2),
            'started_at' => now()->subMinutes(2),
            'finished_at' => now()->subMinute(),
        ];
    }

    public function requested(): static
    {
        return $this->state(fn () => ['status' => PipelineRunStatus::Requested, 'started_at' => null, 'finished_at' => null]);
    }

    public function running(): static
    {
        return $this->state(fn () => ['status' => PipelineRunStatus::Running, 'finished_at' => null]);
    }

    public function failed(): static
    {
        return $this->state(fn () => ['status' => PipelineRunStatus::Failed, 'failed_check' => 'row_count']);
    }
}
