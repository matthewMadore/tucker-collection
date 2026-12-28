<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Series;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Series>
 */
final class SeriesFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<model-property<Series>, mixed>
     */
    public function definition(): array
    {
        $name = rtrim(fake()->unique()->sentence(2), '.');

        return [
            'name' => ucwords($name),
            'slug' => Str::slug($name),
        ];
    }
}
