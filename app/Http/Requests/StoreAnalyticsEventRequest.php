<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\AnalyticsEventType;
use App\Enums\ArtPieceStatus;
use App\Models\Character;
use App\Models\Series;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Rules\Password;

/**
 * An event from a visitor's browser (navigator.sendBeacon). Checked
 * against the contract in analytics/docs/events.md; anything else is
 * rejected, so the pipeline can trust what it reads.
 */
class StoreAnalyticsEventRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|File|Password|\Stringable>|string>
     */
    public function rules(): array
    {
        $publicPiece = Rule::exists('art_pieces', 'id')->whereIn('status', array_map(
            fn (ArtPieceStatus $status): string => $status->value,
            ArtPieceStatus::publicCases(),
        ));

        return [
            'event_uuid' => ['required', 'uuid'],
            'event_type' => ['required', Rule::in(array_map(fn (AnalyticsEventType $type) => $type->value, AnalyticsEventType::fromBrowser()))],
            'visitor_id' => ['required', 'uuid'],
            'path' => ['required', 'string', 'max:255', 'starts_with:/'],
            'art_piece_id' => ['nullable', 'integer', 'required_if:event_type,photo_view,ask_clicked', $publicPiece],
            'image_id' => [
                'nullable',
                'integer',
                'required_if:event_type,photo_view',
                Rule::exists('art_piece_images', 'id')->where('art_piece_id', $this->integer('art_piece_id')),
            ],
            'image_position' => ['nullable', 'integer', 'min:0', 'max:'.(StoreArtPieceRequest::MAX_IMAGES - 1), 'required_if:event_type,photo_view'],
            'filter' => [
                'nullable',
                'string',
                'required_if:event_type,filter_used',
                // A series by its slug; a character as "character:<slug>" (a
                // character and a series can share a slug, like SpongeBob).
                Rule::in([
                    'all',
                    'sold',
                    ...Series::all(['slug'])->map(fn (Series $series): string => $series->slug)->all(),
                    ...Character::all(['slug'])->map(fn (Character $character): string => "character:{$character->slug}")->all(),
                ]),
            ],
            'referrer' => ['nullable', 'string', 'max:2048'],
        ];
    }

    /**
     * The validated fields the recorder stores, typed (null when not sent).
     *
     * @return array{event_uuid: string, visitor_id: string, path: string, art_piece_id: ?int, image_id: ?int, image_position: ?int, filter: ?string, referrer: ?string}
     */
    public function eventFields(): array
    {
        $integer = fn (string $key): ?int => $this->filled($key) ? $this->integer($key) : null;
        $string = fn (string $key): ?string => $this->filled($key) ? $this->string($key)->value() : null;

        return [
            'event_uuid' => $this->string('event_uuid')->value(),
            'visitor_id' => $this->string('visitor_id')->value(),
            'path' => $this->string('path')->value(),
            'art_piece_id' => $integer('art_piece_id'),
            'image_id' => $integer('image_id'),
            'image_position' => $integer('image_position'),
            'filter' => $string('filter'),
            'referrer' => $string('referrer'),
        ];
    }
}
