<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Character;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Character>
 */
final class CharacterFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<model-property<Character>, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->firstName().' '.fake()->lastName();

        return [
            'name' => $name,
            'slug' => Str::slug($name),
        ];
    }
}
