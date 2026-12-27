<?php

declare(strict_types=1);

use App\Enums\AnalyticsEventType;
use App\Models\AnalyticsEvent;
use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\Series;
use App\Models\User;
use Illuminate\Support\Str;

const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148';

/**
 * A valid browser event, with any fields replaced.
 *
 * @param  array<string, string|int|bool|null>  $overrides
 * @return array<string, string|int|bool|null>
 */
function browserEvent(array $overrides = []): array
{
    return [
        'event_uuid' => (string) Str::uuid(),
        'event_type' => 'page_view',
        'visitor_id' => (string) Str::uuid(),
        'path' => '/',
        ...$overrides,
    ];
}

test('a page view is stored, anonymously, with only the referring host and device', function () {
    $piece = ArtPiece::factory()->create(['status' => 'published']);
    $event = browserEvent([
        'path' => "/art/{$piece->id}",
        'art_piece_id' => $piece->id,
        'referrer' => 'https://www.eBay.com/usr/someone?campaign=abc',
    ]);

    $this->withHeader('User-Agent', IPHONE)->postJson(route('events.store'), $event)->assertNoContent();

    $stored = AnalyticsEvent::sole();
    expect($stored->event_type)->toBe(AnalyticsEventType::PageView)
        ->and($stored->only(['event_uuid', 'visitor_id', 'path', 'art_piece_id', 'referrer_host', 'device_class', 'is_bot', 'schema_version']))->toBe([
            'event_uuid' => $event['event_uuid'],
            'visitor_id' => $event['visitor_id'],
            'path' => "/art/{$piece->id}",
            'art_piece_id' => $piece->id,
            'referrer_host' => 'www.ebay.com',
            'device_class' => 'mobile',
            'is_bot' => false,
            'schema_version' => 1,
        ]);
});

test('an event without a user agent is marked as a bot', function () {
    $this->withHeader('User-Agent', '')->postJson(route('events.store'), browserEvent())->assertNoContent();

    expect(AnalyticsEvent::sole()->is_bot)->toBeTrue();
});

test('links within the site have no referrer, and crawlers are kept but marked as bots', function () {
    $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1)')
        ->postJson(route('events.store'), browserEvent(['referrer' => 'http://localhost/about']))
        ->assertNoContent();

    $stored = AnalyticsEvent::sole();
    expect($stored->referrer_host)->toBeNull()->and($stored->is_bot)->toBeTrue();
});

test('photo views, filter uses and Ask clicks are stored with their details', function () {
    $series = Series::factory()->create(['slug' => 'the-simpsons']);
    $piece = ArtPiece::factory()->create(['status' => 'published']);
    $image = ArtPieceImage::factory()->for($piece)->create(['position' => 2]);

    $this->postJson(route('events.store'), browserEvent(['event_type' => 'photo_view', 'art_piece_id' => $piece->id, 'image_id' => $image->id, 'image_position' => 2]))->assertNoContent();
    $this->postJson(route('events.store'), browserEvent(['event_type' => 'filter_used', 'filter' => $series->slug]))->assertNoContent();
    $this->postJson(route('events.store'), browserEvent(['event_type' => 'filter_used', 'filter' => 'sold']))->assertNoContent();
    $this->postJson(route('events.store'), browserEvent(['event_type' => 'ask_clicked', 'art_piece_id' => $piece->id]))->assertNoContent();

    expect(AnalyticsEvent::orderBy('id')->get()->map->only(['event_type', 'image_id', 'image_position', 'filter'])->all())->toBe([
        ['event_type' => AnalyticsEventType::PhotoView, 'image_id' => $image->id, 'image_position' => 2, 'filter' => null],
        ['event_type' => AnalyticsEventType::FilterUsed, 'image_id' => null, 'image_position' => null, 'filter' => 'the-simpsons'],
        ['event_type' => AnalyticsEventType::FilterUsed, 'image_id' => null, 'image_position' => null, 'filter' => 'sold'],
        ['event_type' => AnalyticsEventType::AskClicked, 'image_id' => null, 'image_position' => null, 'filter' => null],
    ]);
});

test('a retried beacon (same event uuid) is stored once', function () {
    $event = browserEvent();

    $this->postJson(route('events.store'), $event)->assertNoContent();
    $this->postJson(route('events.store'), $event)->assertNoContent();

    expect(AnalyticsEvent::count())->toBe(1);
});

test('a logged-in admin browsing the site is not recorded', function () {
    $this->actingAs(User::factory()->create())
        ->postJson(route('events.store'), browserEvent())
        ->assertNoContent();

    expect(AnalyticsEvent::count())->toBe(0);
});

test('events outside the contract are rejected', function (Closure $overrides, string $field) {
    $this->postJson(route('events.store'), browserEvent($overrides()))->assertJsonValidationErrors($field);

    expect(AnalyticsEvent::count())->toBe(0);
})->with([
    'unknown type' => [fn () => ['event_type' => 'scroll'], 'event_type'],
    'contact_sent from a browser' => [fn () => ['event_type' => 'contact_sent'], 'event_type'],
    'visitor id that is not a uuid' => [fn () => ['visitor_id' => 'abc'], 'visitor_id'],
    'event uuid missing' => [fn () => ['event_uuid' => null], 'event_uuid'],
    'path not starting with /' => [fn () => ['path' => 'https://evil.example'], 'path'],
    'draft piece' => [fn () => ['art_piece_id' => ArtPiece::factory()->create(['status' => 'draft'])->id], 'art_piece_id'],
    'Ask without a piece' => [fn () => ['event_type' => 'ask_clicked'], 'art_piece_id'],
    'photo view without a photo' => [fn () => ['event_type' => 'photo_view', 'art_piece_id' => ArtPiece::factory()->create(['status' => 'published'])->id, 'image_position' => 0], 'image_id'],
    "another piece's photo" => [function () {
        $piece = ArtPiece::factory()->create(['status' => 'published']);
        $otherImage = ArtPieceImage::factory()->for(ArtPiece::factory())->create();

        return ['event_type' => 'photo_view', 'art_piece_id' => $piece->id, 'image_id' => $otherImage->id, 'image_position' => 0];
    }, 'image_id'],
    'unknown filter' => [fn () => ['event_type' => 'filter_used', 'filter' => 'drop table'], 'filter'],
]);

test('the collector needs no CSRF token but is rate-limited', function () {
    foreach (range(1, 120) as $attempt) {
        $this->post(route('events.store'), browserEvent())->assertNoContent();
    }

    $this->post(route('events.store'), browserEvent())->assertTooManyRequests();
});
