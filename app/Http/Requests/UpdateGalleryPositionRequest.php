<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGalleryPositionRequest extends FormRequest
{
    /**
     * Empty unranks the piece. A number past the last ranked piece puts it
     * last among them.
     *
     * @return array<string, list<string|ValidationRule|Rule|\Stringable>|string>
     */
    public function rules(): array
    {
        return [
            'gallery_position' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
