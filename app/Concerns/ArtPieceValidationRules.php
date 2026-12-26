<?php

namespace App\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;

trait ArtPieceValidationRules
{
    /**
     * Get the validation rules for a piece's details, shared by adding and
     * editing a piece. Price arrives in dollars (e.g. "49.99"); the
     * controller converts it to cents. The series is a name: an existing
     * one, or a new one created on save.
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
        ];
    }
}
