<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

/**
 * Swapping one photo for a new file, keeping its place in the order.
 */
class ReplaceArtPieceImageRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|Rule|\Stringable>|string>
     */
    public function rules(): array
    {
        return [
            'image' => [
                'required',
                File::types(StoreArtPieceRequest::ACCEPTED_IMAGE_EXTENSIONS)->max(StoreArtPieceRequest::MAX_IMAGE_KILOBYTES),
            ],
        ];
    }
}
