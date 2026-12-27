<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Concerns\ReadsUploadedImages;
use App\Models\ArtPiece;
use App\Rules\MaxTotalFileSize;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * Adding photos to an existing piece. Same per-file and per-request limits
 * as creating one, and the piece's total stays within MAX_IMAGES.
 */
class StoreArtPieceImagesRequest extends FormRequest
{
    use ReadsUploadedImages;

    /**
     * @return array<string, list<string|ValidationRule|File|Password|\Stringable>|string>
     */
    public function rules(): array
    {
        return [
            'images' => [
                'required',
                'array',
                'max:'.StoreArtPieceRequest::MAX_IMAGES,
                new MaxTotalFileSize(StoreArtPieceRequest::MAX_TOTAL_KILOBYTES),
            ],
            'images.*' => [
                'required',
                File::types(StoreArtPieceRequest::ACCEPTED_IMAGE_EXTENSIONS)->max(StoreArtPieceRequest::MAX_IMAGE_KILOBYTES),
            ],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $artPiece = $this->route('artPiece');
                $adding = is_array($this->file('images')) ? count($this->file('images')) : 0;

                if (! $artPiece instanceof ArtPiece || $adding === 0) {
                    return;
                }

                $room = StoreArtPieceRequest::MAX_IMAGES - $artPiece->images()->count();

                if ($adding > $room) {
                    $validator->errors()->add('images', __('A piece can have at most :max photos. This one has room for :room more.', [
                        'max' => StoreArtPieceRequest::MAX_IMAGES,
                        'room' => max($room, 0),
                    ]));
                }
            },
        ];
    }
}
