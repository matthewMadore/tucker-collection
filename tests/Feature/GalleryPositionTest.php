<?php

declare(strict_types=1);

use App\Models\ArtPiece;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Each piece's name, in rank order; unranked pieces are left out.
 *
 * @return list<string>
 */
function ranking(): array
{
    return ArtPiece::whereNotNull('gallery_position')->orderBy('gallery_position')->pluck('name')->all();
}

/**
 * Pieces A, B, C ranked 1 to 3, and D unranked.
 *
 * @return array<string, ArtPiece>
 */
function rankedPieces(): array
{
    return [
        'A' => ArtPiece::factory()->create(['name' => 'A', 'gallery_position' => 1]),
        'B' => ArtPiece::factory()->create(['name' => 'B', 'gallery_position' => 2]),
        'C' => ArtPiece::factory()->create(['name' => 'C', 'gallery_position' => 3]),
        'D' => ArtPiece::factory()->create(['name' => 'D']),
    ];
}

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('moving a piece to a rank bumps the pieces from there down one', function () {
    $pieces = rankedPieces();

    $this->patch(route('art-pieces.gallery-position.update', $pieces['D']), ['gallery_position' => 2])
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', 'D moved to #2.');

    expect(ranking())->toBe(['A', 'D', 'B', 'C']);
});

test('moving a ranked piece up or down keeps the ranks without gaps', function (int $to, array $expected) {
    $pieces = rankedPieces();

    $this->patch(route('art-pieces.gallery-position.update', $pieces['A']), ['gallery_position' => $to]);

    expect(ranking())->toBe($expected)
        ->and(ArtPiece::whereNotNull('gallery_position')->orderBy('gallery_position')->pluck('gallery_position')->all())->toBe([1, 2, 3]);
})->with([
    'down one' => [2, ['B', 'A', 'C']],
    'to the end' => [3, ['B', 'C', 'A']],
    'past the end goes last' => [99, ['B', 'C', 'A']],
    'same place' => [1, ['A', 'B', 'C']],
]);

test('clearing the rank unranks the piece and closes the gap', function () {
    $pieces = rankedPieces();

    $this->patch(route('art-pieces.gallery-position.update', $pieces['B']), ['gallery_position' => ''])
        ->assertInertiaFlash('toast.message', 'B is no longer ranked.');

    expect(ranking())->toBe(['A', 'C'])
        ->and($pieces['C']->fresh()->gallery_position)->toBe(2)
        ->and($pieces['B']->fresh()->gallery_position)->toBeNull();
});

test('deleting a ranked piece closes the gap', function () {
    $pieces = rankedPieces();

    $pieces['A']->delete();

    expect(ranking())->toBe(['B', 'C'])
        ->and($pieces['B']->fresh()->gallery_position)->toBe(1);
});

test('reranking does not count as an edit, so the Sold list keeps its order', function () {
    $this->freezeTime();
    $pieces = rankedPieces();
    $before = $pieces['B']->fresh()->updated_at;
    $this->travel(1)->hour();

    $this->patch(route('art-pieces.gallery-position.update', $pieces['D']), ['gallery_position' => 1]);

    expect($pieces['B']->fresh()->updated_at->equalTo($before))->toBeTrue()
        ->and($pieces['D']->fresh()->updated_at->equalTo($before))->toBeTrue();
});

test('a rank must be a whole number from 1', function (int|float|string $value) {
    $pieces = rankedPieces();

    $this->patch(route('art-pieces.gallery-position.update', $pieces['D']), ['gallery_position' => $value])
        ->assertSessionHasErrors('gallery_position');

    expect(ranking())->toBe(['A', 'B', 'C']);
})->with([0, -1, 1.5, 'first']);

test('two pieces can never share a rank', function () {
    ArtPiece::factory()->create(['gallery_position' => 1]);
    /*
     * The rule is checked when a transaction commits; each test runs in one
     * that never does, so check it now instead.
     */
    DB::statement('set constraints art_pieces_gallery_position_unique immediate');

    expect(fn () => ArtPiece::factory()->create(['gallery_position' => 1]))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('guests cannot rank pieces', function () {
    auth()->logout();
    $piece = ArtPiece::factory()->create();

    $this->patch(route('art-pieces.gallery-position.update', $piece), ['gallery_position' => 1])
        ->assertRedirect(route('login'));

    expect($piece->fresh()->gallery_position)->toBeNull();
});
