<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ChatAnswerSource;
use App\Models\ChatQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChatQuestion>
 */
final class ChatQuestionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<model-property<ChatQuestion>, mixed>
     */
    public function definition(): array
    {
        return [
            'question' => rtrim(fake()->sentence(6), '.').'?',
            'answer' => null,
            'source' => ChatAnswerSource::Store,
            'created_at' => now(),
        ];
    }
}
