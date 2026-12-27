<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ArtPieceStatus;
use App\Enums\ContactTopic;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Rules\Password;

/**
 * The public contact form. Anyone can send it, so besides the rate limit
 * (routes/web.php) there's a honeypot: "website" is hidden from people, so
 * only bots fill it in, and a filled-in one is refused.
 */
class StoreContactMessageRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|File|Password|\Stringable>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'topic' => ['required', Rule::enum(ContactTopic::class)],
            // Only pieces visitors can see; drafts stay private.
            'art_piece_id' => [
                'nullable',
                'integer',
                Rule::exists('art_pieces', 'id')->whereIn('status', array_map(
                    fn (ArtPieceStatus $status): string => $status->value,
                    ArtPieceStatus::publicCases(),
                )),
            ],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            // The browser's anonymous analytics id, for the contact_sent event.
            'visitor_id' => ['nullable', 'uuid'],
            'website' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'website.prohibited' => __('Your message could not be sent.'),
            'art_piece_id.exists' => __('That piece is no longer available to ask about.'),
        ];
    }
}
