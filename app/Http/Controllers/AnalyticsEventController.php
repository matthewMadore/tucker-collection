<?php

declare(strict_types=1);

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
final class AnalyticsEventController extends Controller
{
    public function store(StoreAnalyticsEventRequest $request, AnalyticsEventRecorder $recorder): Response
    {
        $recorder->record($request, AnalyticsEventType::from($request->string('event_type')->value()), $request->eventFields());

        return response()->noContent();
    }
}
