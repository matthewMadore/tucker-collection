<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\ArtPiece;
use Illuminate\Contracts\Support\Arrayable;

/**
 * One piece as a gallery card shows it (GalleryCard.vue): the photo, name,
 * price or status, a Scene tag and the number of photos. The images must
 * be loaded, in position order (the first is the cover).
 *
 * @implements Arrayable<string, int|string|bool|null>
 */
final readonly class GalleryCard implements Arrayable
{
    public function __construct(
        public int $id,
        public string $name,
        /** The piece's public page, /art/10/its-name. */
        public string $url,
        public int $priceCents,
        public string $status,
        public string $statusLabel,
        public bool $isScene,
        /** The first photo's smaller copy, or null for a piece with none. */
        public ?string $coverImageUrl,
        public int $imageCount,
    ) {}

    public static function fromArtPiece(ArtPiece $artPiece): self
    {
        return new self(
            id: $artPiece->id,
            name: $artPiece->name,
            url: $artPiece->publicUrl(),
            priceCents: $artPiece->price_cents,
            status: $artPiece->status->value,
            statusLabel: $artPiece->status->label(),
            isScene: $artPiece->is_scene,
            coverImageUrl: $artPiece->images->first()?->thumbnail_url,
            imageCount: $artPiece->images->count(),
        );
    }

    /**
     * The props GalleryCard.vue reads (snake_case, like the rest of the
     * app's props).
     *
     * @return array{id: int, name: string, url: string, price_cents: int, status: string, status_label: string, is_scene: bool, cover_image_url: ?string, image_count: int}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'url' => $this->url,
            'price_cents' => $this->priceCents,
            'status' => $this->status,
            'status_label' => $this->statusLabel,
            'is_scene' => $this->isScene,
            'cover_image_url' => $this->coverImageUrl,
            'image_count' => $this->imageCount,
        ];
    }
}
