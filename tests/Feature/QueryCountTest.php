<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\AuditEntry;
use App\Models\Character;
use App\Models\ChatQuestion;
use App\Models\ContactMessage;
use App\Models\FaqEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Series;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Guards against N+1 queries: a list page must run the same number of
 * queries whether it shows a few rows or many. (Strict mode already throws
 * on lazy-loaded relations; this also catches a query run once per row.)
 */
function queriesFor(string $url): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->get($url)->assertOk();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

/**
 * A published piece with two photos, a series and two characters.
 */
function fullPiece(): ArtPiece
{
    $piece = ArtPiece::factory()->create([
        'status' => 'published',
        'series_id' => Series::factory()->create()->id,
    ]);
    ArtPieceImage::factory()->count(2)->for($piece)->sequence(['position' => 0], ['position' => 1])->create();
    $piece->characters()->attach(Character::factory()->count(2)->create());

    return $piece;
}

/**
 * A paid, shipped order for a new piece.
 */
function fullOrder(): Order
{
    $order = Order::factory()->create(['status' => 'paid', 'placed_at' => now()]);
    OrderItem::factory()->for($order)->for(ArtPiece::factory()->create(['status' => 'sold']), 'artPiece')->create();
    Payment::factory()->for($order)->create(['status' => 'succeeded']);
    Shipment::factory()->for($order)->create();

    return $order;
}

test('the gallery runs the same queries for 2 pieces as for 12', function () {
    fullPiece();
    fullPiece();
    $few = queriesFor(route('home'));

    foreach (range(1, 10) as $ignored) {
        fullPiece();
    }

    expect(queriesFor(route('home')))->toBe($few);
});

test('the admin list pages run the same queries for 2 rows as for 12', function (string $route, Closure $makeRow) {
    $this->actingAs(User::factory()->create());
    $makeRow();
    $makeRow();
    $few = queriesFor(route($route));

    foreach (range(1, 10) as $ignored) {
        $makeRow();
    }

    expect(queriesFor(route($route)))->toBe($few);
})->with([
    'dashboard' => ['dashboard', fn () => fullPiece()],
    'sales' => ['sales.index', fn () => fullOrder()],
    'messages' => ['messages.index', fn () => ContactMessage::factory()->create(['art_piece_id' => fullPiece()->id])],
    'activity' => ['activity.index', fn () => AuditEntry::factory()->create(['action' => AuditAction::PieceEdited])],
    'chat questions' => ['chat-questions.index', fn () => ChatQuestion::factory()->create(['art_piece_id' => fullPiece()->id])],
    'chat answers' => ['faq.index', fn () => FaqEntry::factory()->create()],
]);

test('a piece page runs the same queries for 2 photos as for 12', function () {
    $piece = fullPiece();
    $few = queriesFor($piece->publicUrl());

    ArtPieceImage::factory()->count(10)->for($piece)->sequence(fn ($sequence) => ['position' => $sequence->index + 2])->create();

    expect(queriesFor($piece->publicUrl()))->toBe($few);
});

test('the dashboard\'s reorder list runs the same queries for 2 pieces as for 12', function () {
    $this->actingAs(User::factory()->create());
    fullPiece();
    fullPiece();
    $few = queriesFor(route('dashboard', ['reorder' => 1]));

    foreach (range(1, 10) as $ignored) {
        fullPiece();
    }

    expect(queriesFor(route('dashboard', ['reorder' => 1])))->toBe($few);
});
