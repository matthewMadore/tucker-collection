<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\SitePage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SitePage>
 */
final class SitePageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<model-property<SitePage>, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2),
            'heading' => rtrim(fake()->sentence(4), '.'),
            'body' => fake()->paragraph()."\n\n".fake()->paragraph(),
            'caption' => rtrim(fake()->sentence(5), '.'),
        ];
    }
}
