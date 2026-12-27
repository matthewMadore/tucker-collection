<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Rules\Password;

class ShipOrderRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|File|Password|\Stringable>|string>
     */
    public function rules(): array
    {
        return [
            'tracking_number' => ['required', 'string', 'alpha_num', 'max:35'],
        ];
    }
}
