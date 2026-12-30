<?php

declare(strict_types=1);

namespace App\Data;

/**
 * A piece's details as typed in the add or edit form, validated and
 * converted: the price in cents, and the series and characters as the
 * names typed (created on save if new).
 */
final readonly class ArtPieceDetails
{
    /**
     * @param  list<string>  $characterNames
     */
    public function __construct(
        public string $description,
        public string $extendedDescription,
        public ?string $seriesName,
        public bool $isScene,
        public int $priceCents,
        public array $characterNames,
    ) {}
}
