<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\ArtPiece;
use Illuminate\Contracts\Support\Arrayable;

/**
 * One piece as the dashboard's reorder list shows it (ReorderList.vue): a
 * small photo, the name and the rank. The images must be loaded, in
 * position order (the first is the photo shown).
 *
 * @implements Arrayable<string, int|string|null>
 */
final readonly class ReorderRow implements Arrayable
{
    public function __construct(
        public int $id,
        public string $name,
        /** Its rank (1 shows first), or null if unranked. */
        public ?int $galleryPosition,
        /** The first photo's smallest copy, or null for a piece with none. */
        public ?string $photoUrl,
    ) {}

    public static function fromArtPiece(ArtPiece $artPiece): self
    {
        return new self(
            id: $artPiece->id,
            name: $artPiece->name,
            galleryPosition: $artPiece->gallery_position,
            photoUrl: $artPiece->images->first()?->small_url,
        );
    }

    /**
     * @return array{id: int, name: string, gallery_position: ?int, photo_url: ?string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'gallery_position' => $this->galleryPosition,
            'photo_url' => $this->photoUrl,
        ];
    }
}
