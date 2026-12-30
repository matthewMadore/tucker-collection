<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\Character;
use Illuminate\Contracts\Support\Arrayable;

/**
 * One piece as an admin dashboard card shows it (Dashboard.vue): the
 * gallery card's admin twin (name, show, characters, price and photo
 * count), with its status and gallery rank. The images (in position
 * order), the series and the characters must be loaded.
 *
 * @implements Arrayable<string, int|string|bool|null|list<string>>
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
        /** The show (series) name, or null for none. */
        public ?string $seriesName,
        /** @var list<string> */
        public array $characterNames,
        /** The description and whether there's more, as the gallery card shows them. */
        public string $description,
        public bool $hasMoreDescription,
    ) {}

    public static function fromArtPiece(ArtPiece $artPiece): self
    {
        $description = GalleryCard::description($artPiece);

        return new self(
            id: $artPiece->id,
            name: $artPiece->name,
            priceCents: $artPiece->price_cents,
            status: $artPiece->status->value,
            galleryPosition: $artPiece->gallery_position,
            images: array_values($artPiece->images->map(fn (ArtPieceImage $image): string => $image->thumbnail_url)->all()),
            seriesName: $artPiece->series?->name,
            characterNames: array_values($artPiece->characters->map(fn (Character $character): string => $character->name)->all()),
            description: $description['description'],
            hasMoreDescription: $description['hasMoreDescription'],
        );
    }

    /**
     * @return array{id: int, name: string, price_cents: int, status: string, gallery_position: ?int, images: list<string>, series: ?string, characters: list<string>, description: string, has_more_description: bool}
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
            'series' => $this->seriesName,
            'characters' => $this->characterNames,
            'description' => $this->description,
            'has_more_description' => $this->hasMoreDescription,
        ];
    }
}
