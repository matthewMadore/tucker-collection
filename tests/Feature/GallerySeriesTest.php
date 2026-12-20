<?php

use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\Scene;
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

test('a scene\'s pieces stay together, in scene order, whatever the shuffle', function (int $seed) {
    $scene = Scene::factory()->create();
    ArtPiece::factory()->count(8)->create(['status' => 'published']);
    $storyboard = collect([3, 1, 2])->map(fn (int $position) => ArtPiece::factory()
        ->for($scene)->create(['status' => 'published', 'scene_position' => $position]));

    $ids = collect($this->get(route('home', ['seed' => $seed]))->viewData('page')['props']['artPieces']['data'])->pluck('id')->values();
    $start = $ids->search($storyboard->firstWhere('scene_position', 1)->id);

    expect($ids->slice($start, 3)->values()->all())->toBe([
        $storyboard->firstWhere('scene_position', 1)->id,
        $storyboard->firstWhere('scene_position', 2)->id,
        $storyboard->firstWhere('scene_position', 3)->id,
    ]);
})->with([[1], [2], [3], [4], [5]]);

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

test('typing a new scene creates it, and a piece without a position goes last', function () {
    $this->actingAs(User::factory()->create());

    $this->post('/art-pieces', ['name' => 'Panel A', 'price' => '10', 'scene' => 'Krusty Krab opening']);
    $this->post('/art-pieces', ['name' => 'Panel B', 'price' => '10', 'scene' => 'krusty krab opening']);
    $this->post('/art-pieces', ['name' => 'Panel C', 'price' => '10', 'scene' => 'Krusty Krab opening', 'scene_position' => 7]);

    $scene = Scene::sole();
    expect($scene->name)->toBe('Krusty Krab opening')
        ->and(ArtPiece::orderBy('id')->pluck('scene_position')->all())->toBe([1, 2, 7]);
});

test('editing keeps a piece\'s place in its scene, can move it, and can take it out', function () {
    $this->actingAs(User::factory()->create());
    $scene = Scene::factory()->create(['name' => 'Opening', 'slug' => 'opening']);
    ArtPiece::factory()->for($scene)->create(['scene_position' => 1]);
    $piece = ArtPiece::factory()->for($scene)->create(['scene_position' => 2]);
    $edit = fn (array $fields) => $this->patch(route('art-pieces.update', $piece), ['name' => 'Panel', 'price' => '10', ...$fields]);

    $edit(['scene' => 'Opening']);
    expect($piece->fresh()->scene_position)->toBe(2);

    $edit(['scene' => 'Opening', 'scene_position' => 5]);
    expect($piece->fresh()->scene_position)->toBe(5);

    $edit(['scene' => 'Ending']);
    expect($piece->fresh())
        ->scene->name->toBe('Ending')
        ->scene_position->toBe(1);

    $edit(['scene' => '']);
    expect($piece->fresh())
        ->scene_id->toBeNull()
        ->scene_position->toBeNull();
});

test('a scene position must be a whole number from 1 to 999', function (mixed $position) {
    $this->actingAs(User::factory()->create());

    $this->post('/art-pieces', ['name' => 'Panel', 'price' => '10', 'scene' => 'Opening', 'scene_position' => $position])
        ->assertSessionHasErrors('scene_position');
})->with([[0], [1000], ['first']]);

test('the gallery and admin pages get scene details', function () {
    $this->actingAs(User::factory()->create());
    $scene = Scene::factory()->create(['name' => 'Opening', 'slug' => 'opening']);
    $piece = ArtPiece::factory()->for($scene)->create(['status' => 'published', 'scene_position' => 3]);

    $this->get(route('home'))
        ->assertInertia(fn ($page) => $page
            ->where('artPieces.data.0.scene_name', 'Opening'));
    $this->get(route('art-pieces.show', $piece))
        ->assertInertia(fn ($page) => $page
            ->where('artPiece.scene', 'Opening')
            ->where('artPiece.scene_position', 3)
            ->where('sceneNames', ['Opening']));
});

test('a piece\'s page lists the rest of its storyboard, public pieces only, in order', function () {
    $scene = Scene::factory()->create(['name' => 'Opening', 'slug' => 'opening']);
    $second = ArtPiece::factory()->for($scene)->create(['status' => 'published', 'scene_position' => 2]);
    $first = ArtPiece::factory()->for($scene)->create(['status' => 'sold', 'scene_position' => 1]);
    ArtPiece::factory()->for($scene)->create(['status' => 'draft', 'scene_position' => 3]);
    ArtPieceImage::factory()->for($first)->create(['path' => 'art-pieces/first.jpg']);

    $this->get(route('gallery.show', $second))
        ->assertInertia(fn ($page) => $page
            ->where('scene.name', 'Opening')
            ->has('scene.pieces', 2)
            ->where('scene.pieces.0.id', $first->id)
            ->where('scene.pieces.0.cover_image_url', 'http://localhost/storage/art-pieces/first.jpg')
            ->where('scene.pieces.0.is_current', false)
            ->where('scene.pieces.1.id', $second->id)
            ->where('scene.pieces.1.is_current', true));
});

test('a piece outside a storyboard has no scene on its page', function () {
    $piece = ArtPiece::factory()->create(['status' => 'published']);

    $this->get(route('gallery.show', $piece))
        ->assertInertia(fn ($page) => $page->where('scene', null));
});

test('the storyboards filter shows only pieces in a scene', function () {
    $inScene = ArtPiece::factory()->for(Scene::factory())->create(['status' => 'published']);
    ArtPiece::factory()->create(['status' => 'published']);
    ArtPiece::factory()->for(Scene::factory())->create(['status' => 'draft']);

    $this->get(route('home', ['show' => 'storyboards']))
        ->assertInertia(fn ($page) => $page
            ->has('artPieces.data', 1)
            ->where('artPieces.data.0.id', $inScene->id)
            ->where('storyboardsOnly', true)
            ->where('hasStoryboards', true));
});

test('the storyboards filter is offered only when there are public storyboards', function () {
    ArtPiece::factory()->create(['status' => 'published']);
    ArtPiece::factory()->for(Scene::factory())->create(['status' => 'draft']);

    $this->get(route('home'))
        ->assertInertia(fn ($page) => $page
            ->where('hasStoryboards', false)
            ->where('storyboardsOnly', false));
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
        ->assertJsonMissingPath('props.hasStoryboards');

    // Neither the filter list (series with public pieces) nor the storyboard
    // check ran.
    $queries = collect(DB::getQueryLog())->pluck('query');
    expect($queries->filter(fn (string $sql) => str_contains($sql, 'select "series_id" from "art_pieces"')))->toBeEmpty()
        ->and($queries->filter(fn (string $sql) => str_starts_with($sql, 'select exists')))->toBeEmpty();
});
