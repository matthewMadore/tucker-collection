<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\ArtPiece;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Str;

/**
 * One piece as a gallery card shows it (GalleryCard.vue): the photo, name,
 * show (series), characters, price or status, a Scene tag and the number
 * of photos. The images (in position order; the first is the cover), the
 * series and the characters must be loaded.
 *
 * @implements Arrayable<string, int|string|bool|list<string>|null>
 */
final readonly class GalleryCard implements Arrayable
{
    /**
     * How wide a card shows, for the browser to pick from the srcset: a
     * third of the page (at most 405 px) from tablets up, the page's width
     * on phones. Used by the card's image and the page's preload hint,
     * which must match or the browser fetches the photo twice.
     */
    public const string IMAGE_SIZES = '(min-width: 768px) min(calc((100vw - 64px) / 3), 405px), calc(100vw - 32px)';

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
        /** The cover's sizes for the browser to choose from ('' if none yet). */
        public string $coverSrcset,
        public int $imageCount,
        /** The show (series) name, or null for none. */
        public ?string $seriesName,
        /** The description, at most ArtPiece::DESCRIPTION_MAX ('' for none). */
        public string $description,
        /** Whether the piece's page says more (an extended description). */
        public bool $hasMoreDescription,
    ) {}

    public static function fromArtPiece(ArtPiece $artPiece): self
    {
        $description = self::description($artPiece);

        return new self(
            id: $artPiece->id,
            name: $artPiece->name,
            url: $artPiece->publicUrl(),
            priceCents: $artPiece->price_cents,
            status: $artPiece->status->value,
            statusLabel: $artPiece->status->label(),
            isScene: $artPiece->is_scene,
            coverImageUrl: $artPiece->images->first()?->thumbnail_url,
            coverSrcset: $artPiece->images->first()?->cardSrcset() ?? '',
            imageCount: $artPiece->images->count(),
            seriesName: $artPiece->series?->name,
            description: $description['description'],
            hasMoreDescription: $description['hasMoreDescription'],
        );
    }

    /**
     * The card's description and whether there's more: an extended
     * description, or a description from before the limit that's longer
     * than it (cut at a word).
     *
     * @return array{description: string, hasMoreDescription: bool}
     */
    public static function description(ArtPiece $artPiece): array
    {
        $tooLong = mb_strlen($artPiece->description) > ArtPiece::DESCRIPTION_MAX;

        return [
            'description' => $tooLong ? Str::limit($artPiece->description, ArtPiece::DESCRIPTION_MAX, '', true) : $artPiece->description,
            'hasMoreDescription' => $tooLong || trim($artPiece->extended_description) !== '',
        ];
    }

    /**
     * The props GalleryCard.vue reads (snake_case, like the rest of the
     * app's props).
     *
     * @return array{id: int, name: string, url: string, price_cents: int, status: string, status_label: string, is_scene: bool, cover_image_url: ?string, cover_srcset: string, image_count: int, series: ?string, description: string, has_more_description: bool}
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
            'cover_srcset' => $this->coverSrcset,
            'image_count' => $this->imageCount,
            'series' => $this->seriesName,
            'description' => $this->description,
            'has_more_description' => $this->hasMoreDescription,
        ];
    }
}
