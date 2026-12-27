<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\FaqMatcher;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A visitor's question in the site's chat.
 */
final class AskChatRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:'.FaqMatcher::MAX_QUESTION_LENGTH],
            // The piece whose page the chat was opened on.
            'piece' => ['nullable', 'integer'],
        ];
    }
}
