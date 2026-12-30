<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\Character;
use Illuminate\Contracts\Support\Arrayable;

/**
 * A piece as its public page shows it (gallery/Show.vue): details, the
 * description and its extended part, every photo's URLs in position order,
 * and its characters, each linking to the gallery filtered to them (the
 * gallery's cards don't show characters; the piece's page does). The
 * images and characters must be loaded.
 *
 * @implements Arrayable<string, int|string|bool|list<array<string, int|string>>|array<string, string>|null>
 */
final readonly class PublicArtPiece implements Arrayable
{
    /**
     * @param  list<array{id: int, url: string, small_url: string, thumbnail_url: string, original_url: string}>  $images
     * @param  list<Option>  $characters
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $description,
        /** The rest of the description, shown after it ('' for none). */
        public string $extendedDescription,
        public int $priceCents,
        public string $status,
        public string $statusLabel,
        public bool $isScene,
        public array $images,
        public array $characters,
        /** The show (series), or null for none. */
        public ?Option $series,
    ) {}

    public static function fromArtPiece(ArtPiece $artPiece): self
    {
        return new self(
            id: $artPiece->id,
            name: $artPiece->name,
            description: $artPiece->description,
            extendedDescription: $artPiece->extended_description,
            priceCents: $artPiece->price_cents,
            status: $artPiece->status->value,
            statusLabel: $artPiece->status->label(),
            isScene: $artPiece->is_scene,
            images: array_values($artPiece->images->map(fn (ArtPieceImage $image): array => $image->toDisplayArray())->all()),
            characters: array_values($artPiece->characters->map(fn (Character $character): Option => new Option($character->slug, $character->name))->all()),
            series: $artPiece->series === null ? null : new Option($artPiece->series->slug, $artPiece->series->name),
        );
    }

    /**
     * @return array{id: int, name: string, description: string, extended_description: string, price_cents: int, status: string, status_label: string, is_scene: bool, images: list<array{id: int, url: string, small_url: string, thumbnail_url: string, original_url: string}>, characters: list<array{value: string, label: string}>, series: array{value: string, label: string}|null}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'extended_description' => $this->extendedDescription,
            'price_cents' => $this->priceCents,
            'status' => $this->status,
            'status_label' => $this->statusLabel,
            'is_scene' => $this->isScene,
            'images' => $this->images,
            'characters' => array_map(fn (Option $character): array => $character->toArray(), $this->characters),
            'series' => $this->series?->toArray(),
        ];
    }
}
