<?php

namespace Database\Factories;

use App\Models\ArtPiece;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArtPiece>
 */
class ArtPieceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array{name: string, description: string, price_cents: int, status: string}
     */
    public function definition(): array
    {
        return [
            'name' => rtrim(fake()->sentence(3), '.'),
            'description' => fake()->sentence(),
            'price_cents' => fake()->numberBetween(1000, 100000),
            'status' => 'draft',
        ];
    }
}
