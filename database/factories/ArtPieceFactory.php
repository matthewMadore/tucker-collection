<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ArtPiece;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArtPiece>
 */
final class ArtPieceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<model-property<ArtPiece>, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => rtrim(fake()->sentence(3), '.'),
            'description' => fake()->sentence(),
            'price_cents' => fake()->numberBetween(1000, 100000),
            'status' => 'draft',
            'is_scene' => false,
        ];
    }
}
