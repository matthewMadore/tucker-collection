<?php

declare(strict_types=1);

use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\Series;

test('the public gallery lists published and held pieces, not sold pieces or drafts', function () {
    $published = ArtPiece::factory()->create(['name' => 'Published', 'status' => 'published']);
    ArtPiece::factory()->create(['name' => 'Draft', 'status' => 'draft']);
    $held = ArtPiece::factory()->create(['name' => 'Held', 'status' => 'held']);
    ArtPiece::factory()->create(['name' => 'Sold', 'status' => 'sold']);

    $cards = collect($this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('gallery/Index')->has('artPieces.data', 2))
        ->viewData('page')['props']['artPieces']['data'])->keyBy('id');

    expect($cards->keys()->sort()->values()->all())->toBe([$published->id, $held->id])
        ->and($cards[$held->id]['status_label'])->toBe('On hold');
});

test('the Sold filter lists only sold pieces, most recently sold first', function () {
    ArtPiece::factory()->create(['status' => 'published']);
    ArtPiece::factory()->create(['status' => 'draft']);
    $soldEarlier = ArtPiece::factory()->create(['status' => 'sold', 'updated_at' => now()->subDays(3)]);
    $soldLater = ArtPiece::factory()->create(['status' => 'sold', 'updated_at' => now()->subDay()]);

    $this->get(route('home', ['show' => 'sold']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('soldOnly', true)
            ->has('artPieces.data', 2)
            ->where('artPieces.data.0.id', $soldLater->id)
            ->where('artPieces.data.0.status_label', 'Sold')
            ->where('artPieces.data.1.id', $soldEarlier->id));
});

test('the Sold filter is offered only once something has sold', function () {
    ArtPiece::factory()->create(['status' => 'published']);

    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('hasSold', false)->where('soldOnly', false));

    ArtPiece::factory()->create(['status' => 'sold']);

    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('hasSold', true));
});

test('a series with only sold pieces is not offered as a filter', function () {
    ArtPiece::factory()->for(Series::factory())->create(['status' => 'sold']);

    $this->get(route('home'))->assertInertia(fn ($page) => $page->has('seriesFilters', 0));
});

test('a sold piece still has its own page', function () {
    $sold = ArtPiece::factory()->create(['status' => 'sold']);

    $this->get($sold->publicUrl())
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('artPiece.status_label', 'Sold'));
});

test('a gallery card uses the first image by position as its cover and counts the photos', function () {
    $piece = ArtPiece::factory()->create(['status' => 'published']);
    ArtPieceImage::factory()->for($piece)->create(['path' => 'art-pieces/second.jpg', 'position' => 1]);
    ArtPieceImage::factory()->for($piece)->create(['path' => 'art-pieces/first.jpg', 'position' => 0]);
    $withoutImages = ArtPiece::factory()->create(['status' => 'published']);

    $cards = collect($this->get(route('home'))->viewData('page')['props']['artPieces']['data'])->keyBy('id');

    expect($cards[$withoutImages->id]['cover_image_url'])->toBeNull()
        ->and($cards[$withoutImages->id]['image_count'])->toBe(0)
        ->and($cards[$piece->id]['cover_image_url'])->toBe('http://localhost/storage/art-pieces/first.jpg')
        ->and($cards[$piece->id]['image_count'])->toBe(2);
});

test('a gallery card names the piece\'s show, or none, and not its characters (the admin\'s filter tags)', function () {
    $piece = ArtPiece::factory()->for(Series::factory()->create(['name' => 'The Simpsons']))->create(['status' => 'published']);
    $piece->syncCharacterNames(['Homer', 'Marge']);
    $bare = ArtPiece::factory()->create(['status' => 'published', 'series_id' => null]);

    $cards = collect($this->get(route('home'))->viewData('page')['props']['artPieces']['data'])->keyBy('id');

    expect($cards[$piece->id]['series'])->toBe('The Simpsons')
        ->and($cards[$piece->id])->not->toHaveKey('characters')
        ->and($cards[$bare->id]['series'])->toBeNull();
});

test('a gallery card shows the description and says when the piece\'s page has more', function () {
    $short = ArtPiece::factory()->create(['status' => 'published', 'description' => 'Homer reading', 'extended_description' => '']);
    $more = ArtPiece::factory()->create(['status' => 'published', 'description' => 'Homer reading', 'extended_description' => 'Pencil notes in the margin.']);
    $legacy = ArtPiece::factory()->create(['status' => 'published', 'description' => str_repeat('pencil ', 30)]);

    $cards = collect($this->get(route('home'))->viewData('page')['props']['artPieces']['data'])->keyBy('id');

    expect($cards[$short->id])->toMatchArray(['description' => 'Homer reading', 'has_more_description' => false])
        ->and($cards[$more->id])->toMatchArray(['description' => 'Homer reading', 'has_more_description' => true])
        ->and($cards[$legacy->id]['has_more_description'])->toBeTrue()
        ->and(mb_strlen($cards[$legacy->id]['description']))->toBeLessThanOrEqual(ArtPiece::DESCRIPTION_MAX);

    $this->get($more->publicUrl())
        ->assertInertia(fn ($page) => $page
            ->where('artPiece.description', 'Homer reading')
            ->where('artPiece.extended_description', 'Pencil notes in the margin.'));
});

test('a piece page names its show, as a link value for the gallery filter, or none', function () {
    $piece = ArtPiece::factory()->for(Series::factory()->create(['name' => 'The Simpsons', 'slug' => 'the-simpsons']))->create(['status' => 'published']);
    $bare = ArtPiece::factory()->create(['status' => 'published', 'series_id' => null]);

    $this->get($piece->publicUrl())
        ->assertInertia(fn ($page) => $page->where('artPiece.series', ['value' => 'the-simpsons', 'label' => 'The Simpsons']));
    $this->get($bare->publicUrl())
        ->assertInertia(fn ($page) => $page->where('artPiece.series', null));
});

test('guests can view a published piece with its images in position order', function () {
    $piece = ArtPiece::factory()->create([
        'name' => 'Charcoal Owl',
        'description' => 'Study of a barn owl.',
        'price_cents' => 4999,
        'status' => 'published',
    ]);
    $second = ArtPieceImage::factory()->for($piece)->create(['path' => 'art-pieces/second.jpg', 'position' => 1]);
    $first = ArtPieceImage::factory()->for($piece)->create(['path' => 'art-pieces/first.jpg', 'position' => 0]);

    $this->get($piece->publicUrl())
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('gallery/Show')
            ->where('artPiece.name', 'Charcoal Owl')
            ->where('artPiece.description', 'Study of a barn owl.')
            ->where('artPiece.price_cents', 4999)
            ->where('artPiece.status_label', 'Published')
            // No smaller copies were made, so every URL is the original's.
            ->where('artPiece.images', [
                ['id' => $first->id, 'url' => 'http://localhost/storage/art-pieces/first.jpg', 'small_url' => 'http://localhost/storage/art-pieces/first.jpg', 'thumbnail_url' => 'http://localhost/storage/art-pieces/first.jpg', 'original_url' => 'http://localhost/storage/art-pieces/first.jpg'],
                ['id' => $second->id, 'url' => 'http://localhost/storage/art-pieces/second.jpg', 'small_url' => 'http://localhost/storage/art-pieces/second.jpg', 'thumbnail_url' => 'http://localhost/storage/art-pieces/second.jpg', 'original_url' => 'http://localhost/storage/art-pieces/second.jpg'],
            ])
            ->where('holdMinutes', 20));
});

test('a draft piece is not found on the public site', function () {
    $draft = ArtPiece::factory()->create(['status' => 'draft']);

    $this->get($draft->publicUrl())->assertNotFound();
});

test('a piece address with letters for its number is not found, not a server error', function (string $url) {
    $this->get($url)->assertNotFound();
})->with(['/art/abc', '/art/abc/some-name', '/art/12abc']);

test('checking out a piece address with letters for its number is not found', function () {
    $this->postJson('/art/abc/checkout')->assertNotFound();
});

test('while selling is on, every page gets the Stripe publishable key, and only that key', function () {
    config(['shop.enabled' => true, 'services.stripe.key' => 'pk_test_123', 'services.stripe.secret' => 'sk_test_secret']);
    $piece = ArtPiece::factory()->create(['status' => 'published']);

    foreach ([route('home'), $piece->publicUrl(), route('about')] as $url) {
        $response = $this->get($url)->assertInertia(fn ($page) => $page->where('stripeKey', 'pk_test_123'));

        expect($response->getContent())->not->toContain('sk_test_secret');
    }
});

test('with selling off, or no key, pages get no Stripe key, so Stripe.js never loads', function () {
    config(['shop.enabled' => false, 'services.stripe.key' => 'pk_test_123']);
    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('stripeKey', null));

    config(['shop.enabled' => true, 'services.stripe.key' => '']);
    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('stripeKey', null));
});

test('the under construction banner can be switched on and off, separately from selling', function () {
    config(['shop.enabled' => true, 'shop.under_construction' => true]);
    $this->get(route('home'))->assertInertia(fn ($page) => $page
        ->where('shopEnabled', true)
        ->where('underConstruction', true));

    config(['shop.under_construction' => false]);
    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('underConstruction', false));
});

test('in gallery-only mode, prices still show and the site says nothing is for sale', function () {
    config(['shop.enabled' => false]);
    $piece = ArtPiece::factory()->create(['status' => 'published', 'price_cents' => 4999]);

    $this->get(route('home'))
        ->assertInertia(fn ($page) => $page
            ->where('shopEnabled', false)
            ->where('artPieces.data.0.price_cents', 4999));

    $this->get($piece->publicUrl())
        ->assertInertia(fn ($page) => $page
            ->where('shopEnabled', false)
            ->where('artPiece.price_cents', 4999));
});

test('anyone can read the about page', function () {
    $this->get(route('about'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('gallery/About'));
});

test('the gallery page tells the browser to fetch the first two photos right away', function () {
    $pieces = ArtPiece::factory()->count(3)->create(['status' => 'published']);
    $images = $pieces->map(fn (ArtPiece $piece) => ArtPieceImage::factory()->for($piece)->create(['position' => 0]));
    // Newest first: the last piece created shows first.
    [$first, $second] = [$images[2], $images[1]];

    expect(preloadHints($this->get(route('home'))->getContent()))->toBe([
        ['href' => $first->thumbnail_url, 'fetchpriority' => 'high'],
        ['href' => $second->thumbnail_url, 'fetchpriority' => 'auto'],
    ]);
});

test('a piece page tells the browser to fetch the photo it opens on', function () {
    $piece = ArtPiece::factory()->create(['status' => 'published']);
    $cover = ArtPieceImage::factory()->for($piece)->create(['position' => 0]);
    $second = ArtPieceImage::factory()->for($piece)->create(['position' => 1]);

    expect(preloadHints($this->get($piece->publicUrl())->getContent()))->toBe([['href' => $cover->large_url, 'fetchpriority' => 'high']])
        ->and(preloadHints($this->get($piece->publicUrl().'?photo=2')->getContent()))->toBe([['href' => $second->large_url, 'fetchpriority' => 'high']]);
});

test('a page with no photo asks for none', function () {
    $piece = ArtPiece::factory()->create(['status' => 'published']);

    expect(preloadHints($this->get($piece->publicUrl())->getContent()))->toBe([]);
});
