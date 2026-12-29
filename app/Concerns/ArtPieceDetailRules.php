<?php

declare(strict_types=1);

namespace App\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The rules for a piece's details, on their own so the add and edit forms
 * (ArtPieceValidationRules) and the eBay import (ImportEbayListingsCommand)
 * check them the same way.
 */
trait ArtPieceDetailRules
{
    /**
     * Price arrives in dollars (e.g. "49.99"); the controller converts it to
     * cents. The series and characters are names: existing ones, or new
     * ones created on save.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    public static function artPieceDetailRules(): array
    {
        return [
            'price' => ['required', 'decimal:0,2', 'min:0.01', 'max:1000000'],
            'description' => ['nullable', 'string', 'max:5000'],
            'series' => ['nullable', 'string', 'max:80'],
            'is_scene' => ['nullable', 'boolean'],
            'characters' => ['nullable', 'array', 'max:20'],
            // 60, so "character:<slug>" fits the events' 80-character filter.
            'characters.*' => ['nullable', 'string', 'max:60'],
        ];
    }
}
