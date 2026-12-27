<?php

declare(strict_types=1);

use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\User;

test('guests are redirected to the login page', function () {
    $piece = ArtPiece::factory()->create();

    $this->get(route('art-pieces.show', $piece))
        ->assertRedirect(route('login'));
});

test('the art piece page shows its details and image URLs in position order', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create([
        'name' => 'Charcoal Owl',
        'description' => 'Study of a barn owl.',
        'price_cents' => 4999,
    ]);
    $second = ArtPieceImage::factory()->for($piece)->create(['path' => 'art-pieces/second.jpg', 'position' => 1]);
    $first = ArtPieceImage::factory()->for($piece)->create(['path' => 'art-pieces/first.jpg', 'position' => 0]);

    $this->get(route('art-pieces.show', $piece))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('art-pieces/Show')
            ->where('artPiece.id', $piece->id)
            ->where('artPiece.name', 'Charcoal Owl')
            ->where('artPiece.description', 'Study of a barn owl.')
            ->where('artPiece.price_cents', 4999)
            ->where('artPiece.status', 'draft')
            ->where('artPiece.allowed_statuses', ['published', 'sold'])
            ->where('artPiece.has_open_order', false)
            // No smaller copies were made, so every URL is the original's.
            ->where('artPiece.images', [
                ['id' => $first->id, 'url' => 'http://localhost/storage/art-pieces/first.jpg', 'small_url' => 'http://localhost/storage/art-pieces/first.jpg', 'thumbnail_url' => 'http://localhost/storage/art-pieces/first.jpg', 'original_url' => 'http://localhost/storage/art-pieces/first.jpg'],
                ['id' => $second->id, 'url' => 'http://localhost/storage/art-pieces/second.jpg', 'small_url' => 'http://localhost/storage/art-pieces/second.jpg', 'thumbnail_url' => 'http://localhost/storage/art-pieces/second.jpg', 'original_url' => 'http://localhost/storage/art-pieces/second.jpg'],
            ])
            ->where('statuses', [
                ['value' => 'draft', 'label' => 'Draft'],
                ['value' => 'published', 'label' => 'Published'],
                ['value' => 'held', 'label' => 'On hold'],
                ['value' => 'sold', 'label' => 'Sold'],
            ]));
});

test('an art piece without images has an empty image list', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();

    $this->get(route('art-pieces.show', $piece))
        ->assertInertia(fn ($page) => $page->where('artPiece.images', []));
});

test('a missing art piece returns 404', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/admin/art-pieces/999999')->assertNotFound();
});
