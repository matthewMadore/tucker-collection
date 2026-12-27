<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Rules\Password;

/**
 * Swapping one photo for a new file, keeping its place in the order.
 */
class ReplaceArtPieceImageRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|File|Password|\Stringable>|string>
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
