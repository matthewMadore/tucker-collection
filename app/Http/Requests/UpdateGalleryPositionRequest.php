<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Rules\Password;

class UpdateGalleryPositionRequest extends FormRequest
{
    /**
     * Empty unranks the piece. A number past the last ranked piece puts it
     * last among them.
     *
     * @return array<string, list<string|ValidationRule|File|Password|\Stringable>|string>
     */
    public function rules(): array
    {
        return [
            'gallery_position' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
