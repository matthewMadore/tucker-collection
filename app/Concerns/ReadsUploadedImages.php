<?php

declare(strict_types=1);

namespace App\Concerns;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Typed access to a request's uploaded images and their rotations, in
 * display order, for the requests that upload photos.
 *
 * @phpstan-require-extends FormRequest
 */
trait ReadsUploadedImages
{
    /**
     * @return list<UploadedFile>
     */
    public function uploadedImages(): array
    {
        $files = $this->file('images');

        return is_array($files) ? array_values($files) : [];
    }

    /**
     * How far to turn each image clockwise (0, 90, 180 or 270), in the
     * same order as uploadedImages(); 0 when not given.
     *
     * @return list<int>
     */
    public function imageRotations(): array
    {
        $rotations = [];

        foreach ($this->array('rotations') as $degrees) {
            $rotations[] = is_numeric($degrees) ? (int) $degrees : 0;
        }

        return $rotations;
    }
}
