<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateArtPieceRequest extends FormRequest
{
    /**
     * The same details as adding a piece, without images. Price arrives in
     * dollars; the controller converts it to cents. Orders keep their own
     * name and price snapshots, so editing a piece never changes a past order.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'decimal:0,2', 'min:0.01', 'max:1000000'],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
