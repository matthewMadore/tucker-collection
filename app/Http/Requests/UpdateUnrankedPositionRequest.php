<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\ArtPiece;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Moving an unranked piece within the unranked group (dragged on the
 * dashboard). 1 is the front of the group; a number past the end puts it
 * last. A ranked piece is moved with UpdateGalleryPositionRequest instead.
 */
final class UpdateUnrankedPositionRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'unranked_position' => ['required', 'integer', 'min:1', 'max:100000'],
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

                if ($artPiece instanceof ArtPiece && $artPiece->gallery_position !== null) {
                    $validator->errors()->add('unranked_position', __('This piece is ranked; change its rank instead.'));
                }
            },
        ];
    }
}
