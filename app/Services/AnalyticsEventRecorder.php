<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AnalyticsEventType;
use App\Models\AnalyticsEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Writes one anonymous event for the analytics pipeline, following the
 * contract in analytics/docs/events.md. The user agent and IP are used
 * here, in memory, and never stored: only the device class, whether it's
 * a bot, and the referring site's host are kept.
 */
final class AnalyticsEventRecorder
{
    public function __construct(private readonly UserAgentClassifier $classifier) {}

    /**
     * Record an event, unless a logged-in admin caused it (their own
     * browsing would inflate the numbers). A repeated event_uuid (a
     * retried beacon) is stored once.
     *
     * @param  array{event_uuid?: ?string, visitor_id?: ?string, path: string, art_piece_id?: ?int, image_id?: ?int, image_position?: ?int, filter?: ?string, referrer?: ?string}  $fields
     * @return bool whether a new event was stored
     */
    public function record(Request $request, AnalyticsEventType $type, array $fields): bool
    {
        if ($request->user() !== null) {
            return false;
        }

        $userAgent = $request->userAgent() ?? '';

        return AnalyticsEvent::query()->insertOrIgnore([
            'event_uuid' => $fields['event_uuid'] ?? (string) Str::uuid(),
            'schema_version' => 1,
            'event_type' => $type->value,
            'occurred_at' => now(),
            // Server-side events may not know the browser's visitor id.
            'visitor_id' => $fields['visitor_id'] ?? (string) Str::uuid(),
            'path' => $fields['path'],
            'art_piece_id' => $fields['art_piece_id'] ?? null,
            'image_id' => $fields['image_id'] ?? null,
            'image_position' => $fields['image_position'] ?? null,
            'filter' => $fields['filter'] ?? null,
            'referrer_host' => isset($fields['referrer']) ? $this->referrerHost($fields['referrer'], $request) : null,
            'device_class' => $this->classifier->deviceClass($userAgent),
            'is_bot' => $this->classifier->isBot($userAgent),
        ]) === 1;
    }

    /**
     * Only the referring site's host (no path or query, which can hold
     * search terms and tracking ids), and none for links within this site.
     */
    private function referrerHost(string $referrer, Request $request): ?string
    {
        $host = parse_url($referrer, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = Str::lower($host);

        return $host === Str::lower($request->getHost()) ? null : $host;
    }
}
