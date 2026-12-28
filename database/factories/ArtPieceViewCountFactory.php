<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ArtPiece;
use App\Models\ArtPieceViewCount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArtPieceViewCount>
 */
final class ArtPieceViewCountFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<model-property<ArtPieceViewCount>, mixed>
     */
    public function definition(): array
    {
        $visitors = fake()->numberBetween(1, 200);

        return [
            'art_piece_id' => ArtPiece::factory(),
            'views' => $visitors + fake()->numberBetween(0, 100),
            'visitors' => $visitors,
            'published_at' => now(),
        ];
    }
}
