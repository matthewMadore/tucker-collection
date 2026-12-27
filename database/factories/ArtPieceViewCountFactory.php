<?php

namespace Database\Factories;

use App\Models\ArtPiece;
use App\Models\ArtPieceViewCount;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArtPieceViewCount>
 */
class ArtPieceViewCountFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array{art_piece_id: ArtPieceFactory, views: int, visitors: int, published_at: CarbonImmutable}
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
