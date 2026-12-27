<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Adding or editing an FAQ entry. A draft may have no answer yet; a
 * published one must.
 */
final class SaveFaqEntryRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:200'],
            'answer' => ['nullable', 'string', 'max:2000', 'required_if_accepted:is_published'],
            'keywords' => ['nullable', 'string', 'max:300'],
            'is_published' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'answer.required_if_accepted' => __('Write the answer before publishing.'),
        ];
    }
}
