<?php

namespace App\Http\Requests;

use App\Enums\AnalyticsEventType;
use App\Enums\ArtPieceStatus;
use App\Models\Series;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An event from a visitor's browser (navigator.sendBeacon). Checked
 * against the contract in analytics/docs/events.md; anything else is
 * rejected, so the pipeline can trust what it reads.
 */
class StoreAnalyticsEventRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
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
                Rule::in(['all', 'storyboards', 'sold', ...Series::pluck('slug')->all()]),
            ],
            'referrer' => ['nullable', 'string', 'max:2048'],
        ];
    }
}
