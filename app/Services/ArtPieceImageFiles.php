<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ArtPieceImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Imagick;
use ImagickPixel;
use RuntimeException;
use Throwable;

/**
 * Writes art piece photos to the public disk. Every write gets a new file
 * name, so a replaced or rotated photo gets a new URL and browsers never
 * show a cached copy of the old one.
 *
 * Phone photos are huge (around 24 megapixels and several MB), so each
 * photo also gets smaller WebP copies (SIZES) for the pages to show; the
 * original is kept for "open full size".
 */
final class ArtPieceImageFiles
{
    public const string DIRECTORY = 'art-pieces';

    /**
     * The smaller copies made of every photo: name => longest side in pixels.
     * small fills the little squares (the piece page's thumbnail strip, the
     * photo editor's list) on a sharp phone screen; medium and thumbnail are
     * the gallery card's choices (the browser picks: medium for a desktop
     * card, thumbnail for a sharp phone); large fills the piece page.
     *
     * @var array<string, int>
     */
    public const array SIZES = ['small' => 320, 'medium' => 600, 'thumbnail' => 1200, 'large' => 2000];

    /** The copies a gallery card offers the browser (its srcset). */
    public const array CARD_SIZES = ['medium', 'thumbnail'];

    private const int WEBP_QUALITY = 80;

    /**
     * Where a photo's smaller copy is stored: art-pieces/abc.jpg's thumbnail
     * is art-pieces/sized/abc-thumbnail.webp.
     */
    public static function sizedPath(string $path, string $size): string
    {
        return self::DIRECTORY.'/sized/'.pathinfo($path, PATHINFO_FILENAME).'-'.$size.'.webp';
    }

    /**
     * Strip the upload's metadata, turn it $degrees clockwise (0, 90, 180 or
     * 270; chosen in the upload dialog), then store it and its smaller
     * copies.
     *
     * @return string the path on the disk
     */
    public function store(UploadedFile $image, int $degrees = 0): string
    {
        $this->stripMetadata($image, $degrees);

        $path = $image->store(self::DIRECTORY, ArtPieceImage::DISK);

        if ($path === false) {
            throw new RuntimeException('Failed to store an uploaded art piece image.');
        }

        $this->makeSizesOrDelete($path);

        return $path;
    }

    /**
     * Write a photo's smaller copies (SIZES), replacing any already there.
     * A photo already smaller than a size is copied at its own size.
     */
    public function makeSizes(string $path): void
    {
        $disk = Storage::disk(ArtPieceImage::DISK);
        $largest = max(self::SIZES);

        $contents = (string) $disk->get($path);
        $dimensions = getimagesizefromstring($contents);

        $source = new Imagick;
        /*
         * Lets the JPEG decoder skip detail the copies don't need, which is
         * much faster and lighter for phone photos. Only for photos bigger
         * than the copies: for smaller ones it would enlarge them.
         */
        if ($dimensions !== false && max($dimensions[0], $dimensions[1]) > $largest) {
            $source->setOption('jpeg:size', "{$largest}x{$largest}");
        }
        $source->readImageBlob($contents);

        foreach (self::SIZES as $size => $longestSide) {
            $copy = clone $source;

            if (max($copy->getImageWidth(), $copy->getImageHeight()) > $longestSide) {
                $copy->resizeImage($longestSide, $longestSide, Imagick::FILTER_LANCZOS, 1, true);
            }

            $copy->setImageFormat('webp');
            $copy->setImageCompressionQuality(self::WEBP_QUALITY);

            if ($disk->put(self::sizedPath($path, $size), $copy->getImageBlob()) === false) {
                throw new RuntimeException('Failed to store a smaller copy of an art piece image.');
            }

            $copy->clear();
        }

        $source->clear();
    }

    /**
     * Whether every smaller copy of the photo exists.
     */
    public function hasSizes(string $path): bool
    {
        $disk = Storage::disk(ArtPieceImage::DISK);

        foreach (array_keys(self::SIZES) as $size) {
            if (! $disk->exists(self::sizedPath($path, $size))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Rotate a stored photo (positive degrees = clockwise) and save the
     * result as a new file. The original file is left for the caller to
     * delete once the database points at the new one.
     *
     * @return string the new file's path on the disk
     */
    public function rotate(string $path, int $degrees): string
    {
        $disk = Storage::disk(ArtPieceImage::DISK);

        $imagick = new Imagick;
        $imagick->readImageBlob((string) $disk->get($path));
        $imagick->rotateImage(new ImagickPixel('none'), $degrees);
        // Reset the virtual canvas, or some formats keep the old offset.
        $imagick->setImagePage(0, 0, 0, 0);

        $newPath = self::DIRECTORY.'/'.Str::random(40).'.'.pathinfo($path, PATHINFO_EXTENSION);

        if ($disk->put($newPath, $imagick->getImageBlob()) === false) {
            throw new RuntimeException('Failed to store a rotated art piece image.');
        }

        $imagick->clear();

        $this->makeSizesOrDelete($newPath);

        return $newPath;
    }

    /**
     * Delete photos and their smaller copies.
     *
     * @param  string|array<int, string>  $paths
     */
    public function delete(string|array $paths): void
    {
        $paths = (array) $paths;

        $sizedPaths = [];
        foreach ($paths as $path) {
            foreach (array_keys(self::SIZES) as $size) {
                $sizedPaths[] = self::sizedPath($path, $size);
            }
        }

        Storage::disk(ArtPieceImage::DISK)->delete([...$paths, ...$sizedPaths]);
    }

    /**
     * Make a newly written photo's smaller copies; if that fails, delete the
     * photo too, so no file is left that nothing points at.
     */
    private function makeSizesOrDelete(string $path): void
    {
        try {
            $this->makeSizes($path);
        } catch (Throwable $exception) {
            $this->delete($path);

            throw $exception;
        }
    }

    /**
     * Photos are public, and phone photos carry EXIF metadata: often the GPS
     * location they were taken at (home), plus device details. Rewrites the
     * upload without it. The rotation tag goes too, so the rotation is applied
     * to the pixels first; the color profile is kept, so wide-gamut (Display
     * P3) phone photos of art don't come out washed out. Then the chosen
     * extra turn is applied, in the same pass, so the file is only
     * re-encoded once.
     */
    private function stripMetadata(UploadedFile $image, int $degrees = 0): void
    {
        $imagick = new Imagick($image->getRealPath());
        $colorProfile = $imagick->getImageProfiles('icc')['icc'] ?? null;

        $imagick->autoOrient();
        $imagick->stripImage();

        if ($degrees % 360 !== 0) {
            $imagick->rotateImage(new ImagickPixel('none'), $degrees);
            // Reset the virtual canvas, or some formats keep the old offset.
            $imagick->setImagePage(0, 0, 0, 0);
        }

        if (is_string($colorProfile)) {
            $imagick->profileImage('icc', $colorProfile);
        }

        $imagick->writeImage($image->getRealPath());
        $imagick->clear();
    }
}
