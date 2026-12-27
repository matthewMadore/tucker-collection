<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\ArtPieceImageFiles;
use Database\Factories\ArtPieceImageFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * @property string $path the file's path on the disk, e.g. art-pieces/abc.jpg
 * @property int $position
 * @property-read string $url
 * @property-read string $small_url
 * @property-read string $thumbnail_url
 * @property-read string $large_url
 */
final class ArtPieceImage extends Model
{
    /** @use HasFactory<ArtPieceImageFactory> */
    use HasFactory;

    /**
     * The disk uploaded art piece images are stored on.
     */
    public const string DISK = 'public';

    protected $fillable = ['art_piece_id', 'path', 'position'];

    /**
     * @return BelongsTo<ArtPiece, $this>
     */
    public function artPiece(): BelongsTo
    {
        return $this->belongsTo(ArtPiece::class);
    }

    /**
     * The public URL for the original file, built from its path on the disk.
     *
     * @return Attribute<string, never>
     */
    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => Storage::disk(self::DISK)->url($this->path));
    }

    /**
     * The little-square copy (thumbnail strips), or the original until it's made.
     *
     * @return Attribute<string, never>
     */
    protected function smallUrl(): Attribute
    {
        return Attribute::get(fn (): string => $this->sizedUrl('small'));
    }

    /**
     * The URL of the gallery-card copy.
     *
     * @return Attribute<string, never>
     */
    protected function thumbnailUrl(): Attribute
    {
        return Attribute::get(fn (): string => $this->sizedUrl('thumbnail'));
    }

    /**
     * The URL of the large copy, for the piece page.
     *
     * @return Attribute<string, never>
     */
    protected function largeUrl(): Attribute
    {
        return Attribute::get(fn (): string => $this->sizedUrl('large'));
    }

    /**
     * The gallery card's choices for the browser: "url 600w, url 1200w",
     * from the copies that exist (empty until they're made, so the card
     * falls back to its single image). The width is each copy's longest
     * side, a hint for choosing: a portrait photo's copy is narrower, which
     * only makes the browser pick a slightly smaller one.
     */
    public function cardSrcset(): string
    {
        $disk = Storage::disk(self::DISK);
        $choices = [];

        foreach (ArtPieceImageFiles::CARD_SIZES as $size) {
            $path = ArtPieceImageFiles::sizedPath($this->path, $size);

            if ($disk->exists($path)) {
                $choices[] = $disk->url($path).' '.ArtPieceImageFiles::SIZES[$size].'w';
            }
        }

        return implode(', ', $choices);
    }

    /**
     * A smaller copy's URL, or the original's if the copy hasn't been made
     * (a photo from before copies existed, until app:make-photo-sizes runs).
     */
    private function sizedUrl(string $size): string
    {
        $disk = Storage::disk(self::DISK);
        $sizedPath = ArtPieceImageFiles::sizedPath($this->path, $size);

        return $disk->url($disk->exists($sizedPath) ? $sizedPath : $this->path);
    }

    /**
     * The URLs a page needs to show this photo.
     *
     * @return array{id: int, url: string, small_url: string, thumbnail_url: string, original_url: string}
     */
    public function toDisplayArray(): array
    {
        return [
            'id' => $this->id,
            'url' => $this->large_url,
            'small_url' => $this->small_url,
            'thumbnail_url' => $this->thumbnail_url,
            'original_url' => $this->url,
        ];
    }
}
