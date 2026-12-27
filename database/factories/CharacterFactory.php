<?php

namespace Database\Factories;

use App\Models\Character;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Character>
 */
class CharacterFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array{name: string, slug: string}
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
