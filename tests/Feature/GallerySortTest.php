<?php

declare(strict_types=1);

use App\Data\Option;
use App\Enums\GallerySort;
use App\Models\ArtPiece;
use App\Models\ArtPieceViewCount;
use App\Models\Character;
use App\Models\Series;

/**
 * The gallery's piece ids, in order, for these query parameters.
 *
 * @param  array<string, string>  $query
 * @return list<int>
 */
function galleryOrder(array $query = []): array
{
    return collect(test()->get(route('home', $query))->viewData('page')['props']['artPieces']['data'])->pluck('id')->all();
}

function viewed(ArtPiece $piece, int $views): ArtPiece
{
    ArtPieceViewCount::factory()->for($piece)->create(['views' => $views, 'visitors' => $views]);

    return $piece;
}

test('most viewed puts the most viewed first, ties and unviewed pieces in the usual order', function () {
    $ranked = ArtPiece::factory()->create(['status' => 'published', 'gallery_position' => 1]);
    $unviewed = ArtPiece::factory()->create(['status' => 'published']);
    $popular = viewed(ArtPiece::factory()->create(['status' => 'published']), 50);
    $tiedOlder = viewed(ArtPiece::factory()->create(['status' => 'published']), 10);
    $tiedNewer = viewed(ArtPiece::factory()->create(['status' => 'published']), 10);

    expect(galleryOrder(['sort' => 'most-viewed']))->toBe([$popular->id, $tiedNewer->id, $tiedOlder->id, $ranked->id, $unviewed->id])
        ->and(galleryOrder())->toBe([$ranked->id, $tiedNewer->id, $tiedOlder->id, $popular->id, $unviewed->id]);
});

test('most viewed works with a series, a character or Sold', function () {
    $simpsons = Series::factory()->create(['slug' => 'the-simpsons']);
    $bob = Character::factory()->create(['slug' => 'sideshow-bob']);
    $quiet = ArtPiece::factory()->for($simpsons)->hasAttached($bob)->create(['status' => 'published']);
    $loud = viewed(ArtPiece::factory()->for($simpsons)->hasAttached($bob)->create(['status' => 'published']), 9);
    viewed(ArtPiece::factory()->create(['status' => 'published']), 99);
    $soldQuiet = ArtPiece::factory()->create(['status' => 'sold']);
    $soldLoud = viewed(ArtPiece::factory()->create(['status' => 'sold', 'updated_at' => now()->subWeek()]), 5);

    expect(galleryOrder(['series' => 'the-simpsons', 'sort' => 'most-viewed']))->toBe([$loud->id, $quiet->id])
        ->and(galleryOrder(['character' => 'sideshow-bob', 'sort' => 'most-viewed']))->toBe([$loud->id, $quiet->id])
        ->and(galleryOrder(['show' => 'sold', 'sort' => 'most-viewed']))->toBe([$soldLoud->id, $soldQuiet->id])
        ->and(galleryOrder(['show' => 'sold']))->toBe([$soldQuiet->id, $soldLoud->id]);
});

test('the page gets the sort and its options, and an unknown sort is the usual order', function () {
    $this->get(route('home', ['sort' => 'most-viewed']))
        ->assertInertia(fn ($page) => $page
            ->where('sort', 'most-viewed')
            ->where('sortOptions', array_map(fn (Option $option): array => $option->toArray(), GallerySort::options())));

    $this->get(route('home', ['sort' => 'cheapest']))
        ->assertInertia(fn ($page) => $page->where('sort', 'featured'));
});

test('endless scroll keeps the most viewed order across batches', function () {
    $pieces = ArtPiece::factory()->count(26)->create(['status' => 'published']);
    $pieces->each(fn (ArtPiece $piece, int $index) => viewed($piece, $index + 1));

    $order = [...galleryOrder(['sort' => 'most-viewed']), ...galleryOrder(['sort' => 'most-viewed', 'page' => '2'])];

    expect($order)->toBe($pieces->reverse()->pluck('id')->values()->all());
});

test('a piece\'s view count goes when the piece is deleted', function () {
    $piece = viewed(ArtPiece::factory()->create(), 3);

    $piece->delete();

    expect(ArtPieceViewCount::count())->toBe(0);
});
