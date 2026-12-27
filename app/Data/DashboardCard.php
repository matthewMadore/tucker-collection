<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use Illuminate\Contracts\Support\Arrayable;

/**
 * One piece as an admin dashboard card shows it (Dashboard.vue): the
 * gallery card's admin twin, with its status and gallery rank. The images
 * must be loaded, in position order.
 *
 * @implements Arrayable<string, int|string|null|list<string>>
 */
final readonly class DashboardCard implements Arrayable
{
    /**
     * @param  ?int  $galleryPosition  its rank in the gallery (1 shows first), or null if unranked
     * @param  list<string>  $images  each photo's gallery-card copy, cover first
     */
    public function __construct(
        public int $id,
        public string $name,
        public int $priceCents,
        public string $status,
        public ?int $galleryPosition,
        public array $images,
    ) {}

    public static function fromArtPiece(ArtPiece $artPiece): self
    {
        return new self(
            id: $artPiece->id,
            name: $artPiece->name,
            priceCents: $artPiece->price_cents,
            status: $artPiece->status->value,
            galleryPosition: $artPiece->gallery_position,
            images: array_values($artPiece->images->map(fn (ArtPieceImage $image): string => $image->thumbnail_url)->all()),
        );
    }

    /**
     * @return array{id: int, name: string, price_cents: int, status: string, gallery_position: ?int, images: list<string>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'price_cents' => $this->priceCents,
            'status' => $this->status,
            'gallery_position' => $this->galleryPosition,
            'images' => $this->images,
        ];
    }
}
