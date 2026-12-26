<?php

namespace App\Http\Controllers;

use App\Enums\AnalyticsEventType;
use App\Http\Requests\StoreAnalyticsEventRequest;
use App\Services\AnalyticsEventRecorder;
use Illuminate\Http\Response;

/**
 * The collector for visitors' views and clicks (POST /events). Browsers
 * send these with navigator.sendBeacon, so the route skips CSRF (beacons
 * can't add the token); it only accepts anonymous, validated events and
 * is rate-limited.
 */
class AnalyticsEventController extends Controller
{
    public function store(StoreAnalyticsEventRequest $request, AnalyticsEventRecorder $recorder): Response
    {
        /** @var array{event_uuid: string, visitor_id: string, path: string, art_piece_id?: ?int, image_id?: ?int, image_position?: ?int, filter?: ?string, referrer?: ?string} $fields */
        $fields = $request->safe()->except('event_type');

        $recorder->record($request, $request->enum('event_type', AnalyticsEventType::class), $fields);

        return response()->noContent();
    }
}
