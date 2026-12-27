<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Data\ArtPieceDetails;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @phpstan-require-extends FormRequest
 */
trait ArtPieceValidationRules
{
    /**
     * Get the validation rules for a piece's details, shared by adding and
     * editing a piece. Price arrives in dollars (e.g. "49.99"); the
     * controller converts it to cents. The series and characters are names:
     * existing ones, or new ones created on save.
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
            'is_scene' => ['nullable', 'boolean'],
            'characters' => ['nullable', 'array', 'max:20'],
            // 60, so "character:<slug>" fits the events' 80-character filter.
            'characters.*' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * The validated details, typed. Price arrives in dollars ("49.99").
     */
    public function artPieceDetails(): ArtPieceDetails
    {
        return new ArtPieceDetails(
            name: $this->string('name')->value(),
            description: $this->string('description')->value(),
            seriesName: $this->filled('series') ? $this->string('series')->value() : null,
            isScene: $this->boolean('is_scene'),
            priceCents: (int) round($this->float('price') * 100),
            characterNames: array_values(array_filter($this->array('characters'), is_string(...))),
        );
    }
}
