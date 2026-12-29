<?php

declare(strict_types=1);

use App\Models\AnalyticsEvent;
use App\Models\ArtPiece;
use App\Models\Character;
use App\Models\Series;
use App\Models\User;

/**
 * The names of a piece's characters, alphabetically.
 *
 * @return list<string>
 */
function characterNames(ArtPiece $piece): array
{
    return $piece->fresh()->characters->pluck('name')->all();
}

test('adding a piece with characters creates new ones and reuses existing ones', function () {
    $this->actingAs(User::factory()->create());
    Character::factory()->create(['name' => 'Sideshow Bob', 'slug' => 'sideshow-bob']);

    $this->post(route('art-pieces.store'), [
        'name' => 'Sketch',
        'price' => '10',
        'characters' => ['sideshow bob ', 'Bart Simpson', 'Bart  simpson', ''],
    ])->assertSessionHasNoErrors();

    expect(characterNames(ArtPiece::sole()))->toBe(['Bart Simpson', 'Sideshow Bob'])
        ->and(Character::count())->toBe(2);
});

test('editing a piece adds and removes characters', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $edit = fn (array $characters) => $this->patch(route('art-pieces.update', $piece), [
        'name' => 'Sketch',
        'price' => '10',
        'characters' => $characters,
    ]);

    $edit(['Homer', 'Marge']);
    expect(characterNames($piece))->toBe(['Homer', 'Marge']);

    $edit(['Marge', 'Lisa']);
    expect(characterNames($piece))->toBe(['Lisa', 'Marge']);

    $edit([]);
    expect(characterNames($piece))->toBe([])
        ->and(Character::count())->toBe(3);
});

test('character names are validated', function (array $characters) {
    $this->actingAs(User::factory()->create());

    $this->post(route('art-pieces.store'), ['name' => 'Sketch', 'price' => '10', 'characters' => $characters])
        ->assertSessionHasErrors();

    expect(ArtPiece::count())->toBe(0)
        ->and(Character::count())->toBe(0);
})->with([
    'a name too long' => [[str_repeat('a', 61)]],
    'too many' => [array_map(fn (int $i) => "Character {$i}", range(1, 21))],
]);

test('the admin pages list a piece\'s characters and suggest the ones some piece uses', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $piece->syncCharacterNames(['Patrick', 'SpongeBob']);
    ArtPiece::factory()->create()->syncCharacterNames(['Plankton']);
    // In no piece (left over, or a typo), so not offered.
    Character::factory()->create(['name' => 'Squidward']);

    $this->get(route('art-pieces.show', $piece))
        ->assertInertia(fn ($page) => $page
            ->where('artPiece.characters', ['Patrick', 'SpongeBob'])
            ->where('characterNames', ['Patrick', 'Plankton', 'SpongeBob']));
    $this->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('characterNames', ['Patrick', 'Plankton', 'SpongeBob']));
});

test('the gallery can show only the pieces a character is in', function () {
    $bob = Character::factory()->create(['slug' => 'sideshow-bob']);
    $withBob = ArtPiece::factory()->hasAttached($bob)->create(['status' => 'published']);
    ArtPiece::factory()->create(['status' => 'published']);

    $this->get(route('home', ['character' => 'sideshow-bob']))
        ->assertInertia(fn ($page) => $page
            ->where('selectedCharacter', 'sideshow-bob')
            ->has('artPieces.data', 1)
            ->where('artPieces.data.0.id', $withBob->id));

    $this->get(route('home', ['character' => 'nobody']))
        ->assertInertia(fn ($page) => $page->where('selectedCharacter', null)->has('artPieces.data', 2));
});

test('the filter lists only characters in gallery pieces, alphabetically', function () {
    $patrick = Character::factory()->create(['name' => 'Patrick', 'slug' => 'patrick']);
    $gary = Character::factory()->create(['name' => 'Gary', 'slug' => 'gary']);
    $draftOnly = Character::factory()->create(['name' => 'Squidward']);
    Character::factory()->create(['name' => 'Unused']);
    ArtPiece::factory()->hasAttached([$patrick, $gary])->create(['status' => 'published']);
    ArtPiece::factory()->hasAttached($draftOnly)->create(['status' => 'draft']);

    $this->get(route('home'))
        ->assertInertia(fn ($page) => $page->where('characterFilters', [
            ['value' => 'gary', 'label' => 'Gary'],
            ['value' => 'patrick', 'label' => 'Patrick'],
        ]));
});

test('a piece\'s page lists its characters as filter links', function () {
    $piece = ArtPiece::factory()->create(['status' => 'published']);
    $piece->syncCharacterNames(['Sideshow Bob']);

    $this->get($piece->publicUrl())
        ->assertInertia(fn ($page) => $page->where('artPiece.characters', [
            ['value' => 'sideshow-bob', 'label' => 'Sideshow Bob'],
        ]));
});

test('deleting a piece or a character removes only the link between them', function () {
    $character = Character::factory()->create();
    $kept = ArtPiece::factory()->hasAttached($character)->create();
    $deleted = ArtPiece::factory()->hasAttached($character)->create();

    $deleted->delete();
    expect($character->artPieces()->pluck('art_pieces.id')->all())->toBe([$kept->id]);

    $character->delete();
    expect($kept->fresh())->not->toBeNull()
        ->and(characterNames($kept))->toBe([]);
});

test('using the character filter is recorded, kept apart from a series with the same slug', function () {
    Character::factory()->create(['slug' => 'spongebob']);
    Series::factory()->create(['slug' => 'spongebob']);
    $event = fn (string $filter) => [
        'event_uuid' => fake()->uuid(),
        'event_type' => 'filter_used',
        'visitor_id' => fake()->uuid(),
        'path' => '/',
        'filter' => $filter,
    ];

    $this->postJson(route('events.store'), $event('character:spongebob'))->assertSuccessful();
    $this->postJson(route('events.store'), $event('spongebob'))->assertSuccessful();
    $this->postJson(route('events.store'), $event('character:nobody'))->assertUnprocessable();

    expect(AnalyticsEvent::pluck('filter')->sort()->values()->all())->toBe(['character:spongebob', 'spongebob']);
});
