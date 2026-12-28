<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\FaqEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FaqEntry>
 */
final class FaqEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<model-property<FaqEntry>, mixed>
     */
    public function definition(): array
    {
        return [
            'question' => rtrim(fake()->sentence(6), '.').'?',
            'answer' => fake()->paragraph(),
            'keywords' => '',
            'is_published' => true,
        ];
    }

    public function draft(): self
    {
        return $this->state(['is_published' => false]);
    }
}
