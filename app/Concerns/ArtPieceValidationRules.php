<?php

namespace App\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;

trait ArtPieceValidationRules
{
    /**
     * Get the validation rules for a piece's details, shared by adding and
     * editing a piece. Price arrives in dollars (e.g. "49.99"); the
     * controller converts it to cents. Series and scene are names: an
     * existing one, or a new one created on save. scene_position is the
     * piece's place in its scene; without one, it goes last.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function artPieceDetailRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'decimal:0,2', 'min:0.01', 'max:1000000'],
            'description' => ['nullable', 'string', 'max:5000'],
            'series' => ['nullable', 'string', 'max:80'],
            'scene' => ['nullable', 'string', 'max:80'],
            'scene_position' => ['nullable', 'integer', 'min:1', 'max:999'],
        ];
    }
}
