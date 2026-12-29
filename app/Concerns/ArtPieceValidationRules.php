<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Data\ArtPieceDetails;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @phpstan-require-extends FormRequest
 */
trait ArtPieceValidationRules
{
    use ArtPieceDetailRules;

    /**
     * The validated details, typed. Price arrives in dollars ("49.99").
     */
    public function artPieceDetails(): ArtPieceDetails
    {
        return new ArtPieceDetails(
            description: $this->string('description')->value(),
            seriesName: $this->filled('series') ? $this->string('series')->value() : null,
            isScene: $this->boolean('is_scene'),
            priceCents: (int) round($this->float('price') * 100),
            characterNames: array_values(array_filter($this->array('characters'), is_string(...))),
        );
    }
}
