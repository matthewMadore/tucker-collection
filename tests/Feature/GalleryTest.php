<?php

use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\Scene;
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

test('a series or storyboard with only sold pieces is not offered as a filter', function () {
    $series = Series::factory()->create();
    $scene = Scene::factory()->create();
    ArtPiece::factory()->create(['status' => 'sold', 'series_id' => $series->id, 'scene_id' => $scene->id, 'scene_position' => 1]);

    $this->get(route('home'))->assertInertia(fn ($page) => $page
        ->has('seriesFilters', 0)
        ->where('hasStoryboards', false));
});

test('a sold piece still has its own page', function () {
    $sold = ArtPiece::factory()->create(['status' => 'sold']);

    $this->get(route('gallery.show', $sold))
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

test('guests can view a published piece with its images in position order', function () {
    $piece = ArtPiece::factory()->create([
        'name' => 'Charcoal Owl',
        'description' => 'Study of a barn owl.',
        'price_cents' => 4999,
        'status' => 'published',
    ]);
    $second = ArtPieceImage::factory()->for($piece)->create(['path' => 'art-pieces/second.jpg', 'position' => 1]);
    $first = ArtPieceImage::factory()->for($piece)->create(['path' => 'art-pieces/first.jpg', 'position' => 0]);

    $this->get(route('gallery.show', $piece))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('gallery/Show')
            ->where('artPiece.name', 'Charcoal Owl')
            ->where('artPiece.description', 'Study of a barn owl.')
            ->where('artPiece.price_cents', 4999)
            ->where('artPiece.status_label', 'Published')
            // No smaller copies were made, so every URL is the original's.
            ->where('artPiece.images', [
                ['id' => $first->id, 'url' => 'http://localhost/storage/art-pieces/first.jpg', 'thumbnail_url' => 'http://localhost/storage/art-pieces/first.jpg', 'original_url' => 'http://localhost/storage/art-pieces/first.jpg'],
                ['id' => $second->id, 'url' => 'http://localhost/storage/art-pieces/second.jpg', 'thumbnail_url' => 'http://localhost/storage/art-pieces/second.jpg', 'original_url' => 'http://localhost/storage/art-pieces/second.jpg'],
            ])
            ->where('holdMinutes', 20));
});

test('a draft piece is not found on the public site', function () {
    $draft = ArtPiece::factory()->create(['status' => 'draft']);

    $this->get(route('gallery.show', $draft))->assertNotFound();
});

test('the piece page gives the card form the Stripe publishable key, and only that key', function () {
    config(['services.stripe.key' => 'pk_test_123', 'services.stripe.secret' => 'sk_test_secret']);
    $piece = ArtPiece::factory()->create(['status' => 'published']);

    $response = $this->get(route('gallery.show', $piece))
        ->assertInertia(fn ($page) => $page->where('stripeKey', 'pk_test_123'));

    expect($response->getContent())->not->toContain('sk_test_secret');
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

    $this->get(route('gallery.show', $piece))
        ->assertInertia(fn ($page) => $page
            ->where('shopEnabled', false)
            ->where('artPiece.price_cents', 4999));
});

test('anyone can read the about page', function () {
    $this->get(route('about'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('gallery/About'));
});
