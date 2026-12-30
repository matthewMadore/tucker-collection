<?php

declare(strict_types=1);

use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\ArtPieceViewCount;
use App\Models\Character;
use App\Models\Series;
use App\Models\User;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('dashboard lists unranked art pieces newest first with their images in position order', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create(['name' => 'Charcoal Owl']);
    ArtPieceImage::factory()->for($piece)->create(['path' => 'art-pieces/second.jpg', 'position' => 1]);
    ArtPieceImage::factory()->for($piece)->create(['path' => 'art-pieces/first.jpg', 'position' => 0]);
    ArtPiece::factory()->create(['name' => 'No Images']);

    $this->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->has('artPieces.data', 2)
            ->where('artPieces.data.0.name', 'No Images')
            ->where('artPieces.data.0.images', [])
            ->where('artPieces.data.0.status', 'draft')
            ->where('artPieces.data.0.gallery_position', null)
            ->where('artPieces.data.1.name', 'Charcoal Owl')
            ->where('artPieces.data.1.images', [
                'http://localhost/storage/art-pieces/first.jpg',
                'http://localhost/storage/art-pieces/second.jpg',
            ]));
});

test('dashboard cards name each piece\'s show and characters, or none', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->for(Series::factory()->create(['name' => 'The Simpsons']))->create();
    $piece->syncCharacterNames(['Homer', 'Marge']);
    $bare = ArtPiece::factory()->create(['series_id' => null]);

    $cards = collect($this->get(route('dashboard'))->viewData('page')['props']['artPieces']['data'])->keyBy('id');

    expect($cards[$piece->id]['series'])->toBe('The Simpsons')
        ->and($cards[$piece->id]['characters'])->toEqualCanonicalizing(['Homer', 'Marge'])
        ->and($cards[$bare->id]['series'])->toBeNull()
        ->and($cards[$bare->id]['characters'])->toBe([]);
});

test('dashboard cards show the characters, the description, and whether there\'s more', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create(['description' => 'Homer reading', 'extended_description' => 'Pencil notes.']);
    $piece->syncCharacterNames(['Homer']);

    $card = $this->get(route('dashboard'))->viewData('page')['props']['artPieces']['data'][0];

    expect($card)->toMatchArray(['id' => $piece->id, 'characters' => ['Homer'], 'description' => 'Homer reading', 'has_more_description' => true]);
});

test('reorder mode lists every piece in gallery order, beyond one page; the normal dashboard doesn\'t load it', function () {
    $this->actingAs(User::factory()->create());
    ArtPiece::factory()->count(25)->create();
    $second = ArtPiece::factory()->create(['name' => 'Second', 'gallery_position' => 2]);
    $first = ArtPiece::factory()->create(['name' => 'First', 'gallery_position' => 1]);
    ArtPieceImage::factory()->for($first)->create(['path' => 'art-pieces/cover.jpg', 'position' => 0]);

    $this->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('reorderPieces', null));

    $rows = $this->get(route('dashboard', ['reorder' => 1]))->viewData('page')['props']['reorderPieces'];

    expect($rows)->toHaveCount(27)
        ->and($rows[0])->toBe(['id' => $first->id, 'name' => 'First', 'gallery_position' => 1, 'photo_url' => 'http://localhost/storage/art-pieces/cover.jpg'])
        ->and($rows[1])->toMatchArray(['id' => $second->id, 'gallery_position' => 2, 'photo_url' => null])
        ->and($rows[2]['gallery_position'])->toBeNull();
});

test('dashboard paginates art pieces 24 per page', function () {
    $this->actingAs(User::factory()->create());
    ArtPiece::factory()->count(25)->create();

    $this->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->has('artPieces.data', 24)
            ->where('artPieces.last_page', 2));

    $this->get(route('dashboard', ['page' => 2]))
        ->assertInertia(fn ($page) => $page->has('artPieces.data', 1));
});

test('dashboard shares the image upload limits with the upload dialog', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('imageUploadLimits', [
                'max_images' => 19,
                'max_image_bytes' => 10 * 1024 * 1024,
                'max_total_bytes' => 80 * 1024 * 1024,
                'accepted_extensions' => ['jpg', 'jpeg', 'png', 'webp'],
            ]));
});

test('dashboard lists ranked pieces first, in gallery order', function () {
    $this->actingAs(User::factory()->create());
    ArtPiece::factory()->create(['name' => 'Unranked']);
    ArtPiece::factory()->create(['name' => 'Second', 'gallery_position' => 2]);
    ArtPiece::factory()->create(['name' => 'First', 'gallery_position' => 1]);

    $this->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('artPieces.data.0.name', 'First')
            ->where('artPieces.data.0.gallery_position', 1)
            ->where('artPieces.data.1.name', 'Second')
            ->where('artPieces.data.2.name', 'Unranked')
            ->where('rankedCount', 2));
});

test('dashboard filters by drafts, sold, scenes, a series or a character, over every status', function () {
    $this->actingAs(User::factory()->create());
    $simpsons = Series::factory()->create(['slug' => 'the-simpsons']);
    $bob = Character::factory()->create(['slug' => 'sideshow-bob']);
    $draft = ArtPiece::factory()->for($simpsons)->hasAttached($bob)->create(['status' => 'draft']);
    $published = ArtPiece::factory()->create(['status' => 'published', 'is_scene' => true]);
    $sold = ArtPiece::factory()->for($simpsons)->create(['status' => 'sold']);

    expect(listedPieceIds('dashboard'))->toEqualCanonicalizing([$draft->id, $published->id, $sold->id])
        ->and(listedPieceIds('dashboard', ['show' => 'drafts']))->toBe([$draft->id])
        ->and(listedPieceIds('dashboard', ['show' => 'sold']))->toBe([$sold->id])
        ->and(listedPieceIds('dashboard', ['show' => 'scenes']))->toBe([$published->id])
        ->and(listedPieceIds('dashboard', ['series' => 'the-simpsons']))->toEqualCanonicalizing([$draft->id, $sold->id])
        ->and(listedPieceIds('dashboard', ['character' => 'sideshow-bob']))->toBe([$draft->id])
        ->and(listedPieceIds('dashboard', ['show' => 'anything-else']))->toHaveCount(3);
});

test('dashboard sorts by most viewed', function () {
    $this->actingAs(User::factory()->create());
    $ranked = ArtPiece::factory()->create(['gallery_position' => 1]);
    $popular = ArtPiece::factory()->create();
    ArtPieceViewCount::factory()->for($popular)->create(['views' => 40, 'visitors' => 40]);

    expect(listedPieceIds('dashboard', ['sort' => 'most-viewed']))->toBe([$popular->id, $ranked->id])
        ->and(listedPieceIds('dashboard'))->toBe([$ranked->id, $popular->id]);
});

test('dashboard menus offer the series, characters and Drafts of every piece, drafts included', function () {
    $this->actingAs(User::factory()->create());
    ArtPiece::factory()->for(Series::factory()->create(['name' => 'Hey Arnold!', 'slug' => 'hey-arnold']))
        ->hasAttached(Character::factory()->create(['name' => 'Helga', 'slug' => 'helga']))
        ->create(['status' => 'draft']);

    $this->get(route('dashboard', ['show' => 'drafts']))
        ->assertInertia(fn ($page) => $page
            ->where('seriesFilters', [['value' => 'hey-arnold', 'label' => 'Hey Arnold!']])
            ->where('characterFilters', [['value' => 'helga', 'label' => 'Helga']])
            ->where('draftsOnly', true)
            ->where('hasDrafts', true)
            ->where('hasSold', false)
            ->where('sort', 'featured'));
});
