<?php

namespace App\Http\Requests;

use App\Models\ArtPieceImage;
use App\Services\ArtPieceImageFiles;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A crop box in the stored photo's own pixels (not screen pixels): the
 * crop dialog converts from what's on screen before sending.
 */
class CropArtPieceImageRequest extends FormRequest
{
    /**
     * Smaller than this is almost certainly a stray click, not a crop.
     */
    public const int MIN_SIDE = 20;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'x' => ['required', 'integer', 'min:0'],
            'y' => ['required', 'integer', 'min:0'],
            'width' => ['required', 'integer', 'min:'.self::MIN_SIDE],
            'height' => ['required', 'integer', 'min:'.self::MIN_SIDE],
        ];
    }

    /**
     * The box must fit inside the photo.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $image = $this->route('image');

                if (! $image instanceof ArtPieceImage || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $size = app(ArtPieceImageFiles::class)->dimensions($image->path);

                if ($this->integer('x') + $this->integer('width') > $size['width']
                    || $this->integer('y') + $this->integer('height') > $size['height']) {
                    $validator->errors()->add('crop', __('The crop area must be inside the photo.'));
                }
            },
        ];
    }
}
