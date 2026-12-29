<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ArtPieceStatus;
use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\Character;
use Illuminate\Contracts\Support\Arrayable;

/**
 * A piece as the admin piece page shows it (art-pieces/Show.vue): its
 * details for the edit form, the status moves allowed now (none while an
 * order is open: checkout and sales own the status then), whether it can
 * be deleted (never once it's been on an order), and its photos. The
 * images must be loaded.
 *
 * @implements Arrayable<string, int|string|bool|null|list<string>|list<array<string, int|string>>>
 */
final readonly class AdminArtPiece implements Arrayable
{
    /**
     * @param  list<string>  $characters  names, for the edit form
     * @param  list<string>  $allowedStatuses  status values it can move to now
     * @param  list<array{id: int, url: string, small_url: string, thumbnail_url: string, original_url: string}>  $images
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $description,
        public ?string $series,
        public bool $isScene,
        public array $characters,
        public int $priceCents,
        public string $status,
        public array $allowedStatuses,
        public bool $hasOpenOrder,
        public bool $canDelete,
        public string $publicUrl,
        public array $images,
        /** The eBay listing it was imported from, or null (added here). */
        public ?string $ebayItemNumber,
    ) {}

    public static function fromArtPiece(ArtPiece $artPiece): self
    {
        $hasOpenOrder = $artPiece->hasOpenOrder();

        return new self(
            id: $artPiece->id,
            name: $artPiece->name,
            description: $artPiece->description,
            series: $artPiece->series?->name,
            isScene: $artPiece->is_scene,
            characters: array_values($artPiece->characters->map(fn (Character $character): string => $character->name)->all()),
            priceCents: $artPiece->price_cents,
            status: $artPiece->status->value,
            allowedStatuses: $hasOpenOrder ? [] : array_map(fn (ArtPieceStatus $status): string => $status->value, $artPiece->status->allowedTransitions()),
            hasOpenOrder: $hasOpenOrder,
            canDelete: ! $artPiece->orderItems()->exists(),
            publicUrl: $artPiece->publicUrl(),
            images: array_values($artPiece->images->map(fn (ArtPieceImage $image): array => $image->toDisplayArray())->all()),
            ebayItemNumber: $artPiece->ebay_item_number,
        );
    }

    /**
     * @return array{id: int, name: string, description: string, series: ?string, is_scene: bool, characters: list<string>, price_cents: int, status: string, allowed_statuses: list<string>, has_open_order: bool, can_delete: bool, public_url: string, images: list<array{id: int, url: string, small_url: string, thumbnail_url: string, original_url: string}>, ebay_item_number: ?string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'series' => $this->series,
            'is_scene' => $this->isScene,
            'characters' => $this->characters,
            'price_cents' => $this->priceCents,
            'status' => $this->status,
            'allowed_statuses' => $this->allowedStatuses,
            'has_open_order' => $this->hasOpenOrder,
            'can_delete' => $this->canDelete,
            'public_url' => $this->publicUrl,
            'images' => $this->images,
            'ebay_item_number' => $this->ebayItemNumber,
        ];
    }
}
