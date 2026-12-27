<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A quarter turn: 90 is clockwise (right), -90 counterclockwise (left).
 * Cropping and other edits happen in photo apps before uploading.
 */
class RotateArtPieceImageRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|\Illuminate\Contracts\Validation\Rule|\Stringable>|string>
     */
    public function rules(): array
    {
        return [
            'degrees' => ['required', 'integer', Rule::in([90, -90])],
        ];
    }
}
