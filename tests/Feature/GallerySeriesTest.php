<?php

use App\Models\ArtPiece;
use App\Models\Series;
use App\Models\User;

test('typing a new series when adding a piece creates it', function () {
    $this->actingAs(User::factory()->create());

    $this->post('/art-pieces', ['name' => 'Sketch', 'price' => '10', 'series' => '  Rugrats '])
        ->assertSessionHasNoErrors();

    $series = Series::sole();
    expect($series->name)->toBe('Rugrats')
        ->and($series->slug)->toBe('rugrats')
        ->and(ArtPiece::sole()->series_id)->toBe($series->id);
});

test('an existing series is reused, whatever the capitalization or spacing', function () {
    $this->actingAs(User::factory()->create());
    $simpsons = Series::factory()->create(['name' => 'The Simpsons', 'slug' => 'the-simpsons']);

    $this->post('/art-pieces', ['name' => 'Sketch', 'price' => '10', 'series' => 'the simpsons ']);

    expect(Series::count())->toBe(1)
        ->and(ArtPiece::sole()->series_id)->toBe($simpsons->id);
});

test('editing a piece can set, change and clear its series', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();

    $this->patch(route('art-pieces.update', $piece), ['name' => 'Sketch', 'price' => '10', 'series' => 'Doug']);
    expect($piece->fresh()->series->name)->toBe('Doug');

    $this->patch(route('art-pieces.update', $piece), ['name' => 'Sketch', 'price' => '10', 'series' => 'Rocko']);
    expect($piece->fresh()->series->name)->toBe('Rocko');

    $this->patch(route('art-pieces.update', $piece), ['name' => 'Sketch', 'price' => '10', 'series' => '']);
    expect($piece->fresh()->series_id)->toBeNull();
});

test('a series name can\'t be longer than 80 characters', function () {
    $this->actingAs(User::factory()->create());

    $this->post('/art-pieces', ['name' => 'Sketch', 'price' => '10', 'series' => str_repeat('a', 81)])
        ->assertSessionHasErrors('series');

    expect(Series::count())->toBe(0);
});

test('the filter lists only series with public pieces, so a new one appears once published', function () {
    $this->actingAs(User::factory()->create());
    Series::factory()->create(['name' => 'Empty', 'slug' => 'empty']);
    $draftOnly = Series::factory()->create(['name' => 'Drafts', 'slug' => 'drafts']);
    ArtPiece::factory()->for($draftOnly)->create(['status' => 'draft']);

    $this->post('/art-pieces', ['name' => 'Sketch', 'price' => '10', 'series' => 'Rugrats']);
    $this->get(route('home'))
        ->assertInertia(fn ($page) => $page->has('seriesFilters', 0));

    ArtPiece::where('name', 'Sketch')->update(['status' => 'published']);
    $this->get(route('home'))
        ->assertInertia(fn ($page) => $page
            ->has('seriesFilters', 1)
            ->where('seriesFilters.0', ['value' => 'rugrats', 'label' => 'Rugrats']));
});

test('the filter lists series alphabetically', function () {
    foreach (['The Simpsons', 'Hey Arnold!', 'Doug'] as $name) {
        ArtPiece::factory()->for(Series::findOrCreateByName($name))->create(['status' => 'published']);
    }

    $this->get(route('home'))
        ->assertInertia(fn ($page) => $page
            ->where('seriesFilters.0.label', 'Doug')
            ->where('seriesFilters.1.label', 'Hey Arnold!')
            ->where('seriesFilters.2.label', 'The Simpsons'));
});

test('the gallery can be filtered to one series', function () {
    $simpsons = Series::factory()->create(['slug' => 'the-simpsons']);
    $piece = ArtPiece::factory()->for($simpsons)->create(['status' => 'published']);
    ArtPiece::factory()->for(Series::factory())->create(['status' => 'published']);
    ArtPiece::factory()->create(['status' => 'published']);
    ArtPiece::factory()->for($simpsons)->create(['status' => 'draft']);

    $this->get(route('home', ['series' => 'the-simpsons']))
        ->assertInertia(fn ($page) => $page
            ->has('artPieces.data', 1)
            ->where('artPieces.data.0.id', $piece->id)
            ->where('selectedSeries', 'the-simpsons'));
});

test('an unknown or missing filter shows everything', function (?string $filter) {
    ArtPiece::factory()->for(Series::factory())->create(['status' => 'published']);
    ArtPiece::factory()->create(['status' => 'published']);

    $this->get(route('home', array_filter(['series' => $filter])))
        ->assertInertia(fn ($page) => $page
            ->has('artPieces.data', 2)
            ->where('selectedSeries', null));
})->with([
    'missing' => [null],
    'unknown' => ['futurama'],
]);

test('the admin pages get the existing series names and the piece\'s series', function () {
    $this->actingAs(User::factory()->create());
    Series::factory()->create(['name' => 'Rugrats', 'slug' => 'rugrats']);
    $piece = ArtPiece::factory()->for(Series::factory()->create(['name' => 'Doug', 'slug' => 'doug']))->create();

    $this->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('seriesNames', ['Doug', 'Rugrats']));
    $this->get(route('art-pieces.show', $piece))
        ->assertInertia(fn ($page) => $page
            ->where('artPiece.series', 'Doug')
            ->where('seriesNames', ['Doug', 'Rugrats']));
});

test('deleting a series leaves its pieces without one', function () {
    $series = Series::factory()->create();
    $piece = ArtPiece::factory()->for($series)->create();

    $series->delete();

    expect($piece->fresh()->series_id)->toBeNull();
});

test('the gallery is shuffled by a seed, the same seed giving the same order', function () {
    $pieces = ArtPiece::factory()->count(12)->create(['status' => 'published']);
    $order = fn (int $seed) => $this->get(route('home', ['seed' => $seed]))
        ->viewData('page')['props']['artPieces']['data'];

    $first = collect($order(111))->pluck('id')->all();

    expect($first)->toHaveCount(12)
        ->and(collect($first)->sort()->values()->all())->toBe($pieces->pluck('id')->sort()->values()->all())
        ->and(collect($order(111))->pluck('id')->all())->toBe($first)
        ->and(collect($order(222))->pluck('id')->all())->not->toBe($first);
});

test('a visit without a seed gets one, sent back to the page for loading more', function () {
    ArtPiece::factory()->create(['status' => 'published']);

    // Small enough for JavaScript to send back exactly (below 2^31).
    $this->get(route('home'))
        ->assertInertia(fn ($page) => $page->where('seed', fn (int $seed) => $seed > 0 && $seed < 2 ** 31));
    $this->get(route('home', ['seed' => 42]))
        ->assertInertia(fn ($page) => $page->where('seed', 42));
});

test('the next batch for endless scroll keeps the filter and the order', function () {
    $spongeBob = Series::factory()->create(['slug' => 'spongebob']);
    ArtPiece::factory()->count(25)->for($spongeBob)->create(['status' => 'published']);
    ArtPiece::factory()->count(5)->for(Series::factory())->create(['status' => 'published']);

    $firstBatch = $this->get(route('home', ['series' => 'spongebob', 'seed' => 7]))->viewData('page')['props']['artPieces'];
    $secondBatch = $this->get(route('home', ['series' => 'spongebob', 'seed' => 7, 'page' => 2]))->viewData('page')['props']['artPieces'];

    $all = collect($firstBatch['data'])->merge($secondBatch['data'])->pluck('id');
    expect($firstBatch['data'])->toHaveCount(24)
        ->and($secondBatch['data'])->toHaveCount(1)
        ->and($all->unique())->toHaveCount(25)
        ->and($all->diff(ArtPiece::where('series_id', $spongeBob->id)->pluck('id')))->toBeEmpty();
});

test('loading more art doesn\'t recompute the filter', function () {
    ArtPiece::factory()->count(25)->for(Series::factory())->create(['status' => 'published']);
    $first = $this->get(route('home', ['seed' => 5]));
    $version = $first->viewData('page')['version'];

    DB::enableQueryLog();
    $this->get(route('home', ['seed' => 5, 'page' => 2]), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $version,
        'X-Inertia-Partial-Component' => 'gallery/Index',
        'X-Inertia-Partial-Data' => 'artPieces',
    ])->assertJsonCount(1, 'props.artPieces.data')
        ->assertJsonMissingPath('props.seriesFilters')
        ->assertJsonMissingPath('props.hasSold');

    // Neither the filter list (series with public pieces) nor the Sold
    // check ran.
    $queries = collect(DB::getQueryLog())->pluck('query');
    expect($queries->filter(fn (string $sql) => str_contains($sql, 'select "series_id" from "art_pieces"')))->toBeEmpty()
        ->and($queries->filter(fn (string $sql) => str_starts_with($sql, 'select exists')))->toBeEmpty();
});
