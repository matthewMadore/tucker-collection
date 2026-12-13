<?php

namespace App\Services;

use App\Models\ArtPieceImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Imagick;
use RuntimeException;

/**
 * Writes art piece photos to the public disk. Every write gets a new file
 * name, so a replaced or cropped photo gets a new URL and browsers never
 * show a cached copy of the old one.
 */
class ArtPieceImageFiles
{
    public const string DIRECTORY = 'art-pieces';

    /**
     * Strip the upload's metadata, then store it.
     *
     * @return string the path on the disk
     */
    public function store(UploadedFile $image): string
    {
        $this->stripMetadata($image);

        $path = $image->store(self::DIRECTORY, ArtPieceImage::DISK);

        if ($path === false) {
            throw new RuntimeException('Failed to store an uploaded art piece image.');
        }

        return $path;
    }

    /**
     * Crop a stored photo to the box (in the photo's pixels) and save the
     * result as a new file. The original file is left for the caller to
     * delete once the database points at the new one.
     *
     * @return string the new file's path on the disk
     */
    public function crop(string $path, int $x, int $y, int $width, int $height): string
    {
        $disk = Storage::disk(ArtPieceImage::DISK);

        $imagick = new Imagick;
        $imagick->readImageBlob((string) $disk->get($path));
        $imagick->cropImage($width, $height, $x, $y);
        // Reset the virtual canvas, or some formats keep the old offset.
        $imagick->setImagePage(0, 0, 0, 0);

        $newPath = self::DIRECTORY.'/'.Str::random(40).'.'.pathinfo($path, PATHINFO_EXTENSION);

        if (! $disk->put($newPath, $imagick->getImageBlob())) {
            throw new RuntimeException('Failed to store a cropped art piece image.');
        }

        $imagick->clear();

        return $newPath;
    }

    /**
     * The stored photo's size in pixels.
     *
     * @return array{width: int, height: int}
     */
    public function dimensions(string $path): array
    {
        $size = getimagesizefromstring((string) Storage::disk(ArtPieceImage::DISK)->get($path));

        if ($size === false) {
            throw new RuntimeException("Can't read the size of {$path}.");
        }

        return ['width' => $size[0], 'height' => $size[1]];
    }

    /**
     * @param  string|array<int, string>  $paths
     */
    public function delete(string|array $paths): void
    {
        Storage::disk(ArtPieceImage::DISK)->delete($paths);
    }

    /**
     * Photos are public, and phone photos carry EXIF metadata: often the GPS
     * location they were taken at (home), plus device details. Rewrites the
     * upload without it. The rotation tag goes too, so the rotation is applied
     * to the pixels first; the color profile is kept, so wide-gamut (Display
     * P3) phone photos of art don't come out washed out.
     */
    private function stripMetadata(UploadedFile $image): void
    {
        $imagick = new Imagick($image->getRealPath());
        $colorProfile = $imagick->getImageProfiles('icc')['icc'] ?? null;

        $imagick->autoOrient();
        $imagick->stripImage();

        if ($colorProfile !== null) {
            $imagick->profileImage('icc', $colorProfile);
        }

        $imagick->writeImage($image->getRealPath());
        $imagick->clear();
    }
}
