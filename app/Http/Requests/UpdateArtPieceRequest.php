<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Concerns\ArtPieceValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Rules\Password;

class UpdateArtPieceRequest extends FormRequest
{
    use ArtPieceValidationRules;

    /**
     * The same details as adding a piece, without images. Price arrives in
     * dollars; the controller converts it to cents. Orders keep their own
     * name and price snapshots, so editing a piece never changes a past order.
     *
     * @return array<string, list<string|ValidationRule|File|Password|\Stringable>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->artPieceDetailRules(),
        ];
    }
}
