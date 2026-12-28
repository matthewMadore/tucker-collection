<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ChatAiCall;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChatAiCall>
 */
final class ChatAiCallFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<model-property<ChatAiCall>, mixed>
     */
    public function definition(): array
    {
        return [
            'input_tokens' => 20_000,
            'output_tokens' => 120,
            'cache_write_tokens' => 0,
            'cache_read_tokens' => 0,
            'cost_microdollars' => 2_060,
            'answered' => true,
            'created_at' => now(),
        ];
    }
}
