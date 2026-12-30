<?php

declare(strict_types=1);

use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

test('guests cannot edit or delete a piece', function () {
    $piece = ArtPiece::factory()->create(['name' => 'Original']);

    $this->patch(route('art-pieces.update', $piece), ['price' => '10'])
        ->assertRedirect(route('login'));
    $this->delete(route('art-pieces.destroy', $piece))
        ->assertRedirect(route('login'));

    expect($piece->fresh()->name)->toBe('Original');
});

test('editing a piece saves its details, converts the price to cents, and builds its name from the show and description', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();

    $this->from(route('art-pieces.show', $piece))
        ->patch(route('art-pieces.update', $piece), [
            'price' => '1250.50',
            'description' => 'Hand-painted, 1999.',
            'series' => 'The Simpsons',
            'characters' => ['Marge', 'Homer'],
        ])
        ->assertRedirect(route('art-pieces.show', $piece))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Art piece updated.']);

    expect($piece->fresh())
        ->name->toBe('The Simpsons: Hand-painted, 1999')
        ->price_cents->toBe(125050)
        ->description->toBe('Hand-painted, 1999.');
});

test('a piece\'s name is its show, its description, both, or "Untitled piece", never its characters', function (?string $series, string $description, string $name) {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();

    $this->patch(route('art-pieces.update', $piece), ['price' => '10', 'series' => $series, 'description' => $description, 'characters' => ['Tommy']])
        ->assertSessionHasNoErrors();

    expect($piece->fresh()->name)->toBe($name);
})->with([
    'show and description' => ['Rugrats', 'Tommy in the sandbox.', 'Rugrats: Tommy in the sandbox'],
    'show only' => ['Rugrats', '', 'Rugrats'],
    'description only, on one line' => [null, "Tommy in\nthe sandbox", 'Tommy in the sandbox'],
    'neither' => [null, '', 'Untitled piece'],
]);

test('clearing the description saves an empty string', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create(['description' => 'Old text']);

    $this->patch(route('art-pieces.update', $piece), ['price' => '10', 'description' => null])
        ->assertSessionHasNoErrors();

    expect($piece->fresh()->description)->toBe('');
});

test('editing saves the extended description, and a description over the limit is refused', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create(['description' => 'Old text']);

    $this->patch(route('art-pieces.update', $piece), ['price' => '10', 'description' => 'Homer reading', 'extended_description' => 'Pencil notes.'])
        ->assertSessionHasNoErrors();
    $this->patch(route('art-pieces.update', $piece), ['price' => '10', 'description' => str_repeat('a', 151)])
        ->assertSessionHasErrors(['description' => 'The description field must not be greater than 150 characters.']);

    expect($piece->fresh())
        ->description->toBe('Homer reading')
        ->extended_description->toBe('Pencil notes.');
});

test('the admin forms get the description limit, to count down to', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();

    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('descriptionMax', 150));
    $this->get(route('art-pieces.show', $piece))->assertInertia(fn ($page) => $page->where('descriptionMax', 150));
});

test('editing rejects invalid details', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create(['name' => 'Original', 'price_cents' => 5000]);

    $this->patch(route('art-pieces.update', $piece), ['price' => '0'])
        ->assertSessionHasErrors(['price']);

    expect($piece->fresh())->name->toBe('Original')->price_cents->toBe(5000);
});

test('editing a piece leaves its past orders unchanged', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create(['name' => 'Original', 'price_cents' => 50000]);
    $item = OrderItem::factory()->for(Order::factory()->create(['status' => 'paid']))->for($piece)
        ->create(['name_snapshot' => 'Original', 'price_cents_snapshot' => 50000]);

    $this->patch(route('art-pieces.update', $piece), ['price' => '900']);

    expect($item->fresh())
        ->name_snapshot->toBe('Original')
        ->price_cents_snapshot->toBe(50000);
});

test('deleting a never-ordered piece removes it, its image rows and its files', function () {
    $disk = Storage::fake('public');
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $images = ArtPieceImage::factory()->count(2)->for($piece)->create();
    foreach ($images as $image) {
        $disk->put($image->path, 'image');
    }

    $this->delete(route('art-pieces.destroy', $piece))
        ->assertRedirect(route('dashboard'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Art piece deleted.']);

    expect(ArtPiece::find($piece->id))->toBeNull()
        ->and(ArtPieceImage::where('art_piece_id', $piece->id)->count())->toBe(0);
    $disk->assertMissing($images->pluck('path')->all());
});

test('a piece that was ever ordered is kept as a sales record', function (string $orderStatus, bool $voided) {
    $disk = Storage::fake('public');
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $image = ArtPieceImage::factory()->for($piece)->create();
    $disk->put($image->path, 'image');
    OrderItem::factory()->for(Order::factory()->create(['status' => $orderStatus]))->for($piece)
        ->create(['voided_at' => $voided ? now() : null]);

    $this->from(route('art-pieces.show', $piece))
        ->delete(route('art-pieces.destroy', $piece))
        ->assertRedirect(route('art-pieces.show', $piece))
        ->assertSessionHasErrors(['delete' => "This piece has been ordered, so it's kept as a sales record. Change it to Draft to hide it."]);

    expect(ArtPiece::find($piece->id))->not->toBeNull();
    $disk->assertExists($image->path);
})->with([
    'open order' => ['paid', false],
    'refunded order' => ['refunded', true],
]);

test('the piece page says whether the piece can be deleted', function () {
    $this->actingAs(User::factory()->create());
    $neverOrdered = ArtPiece::factory()->create();
    $ordered = ArtPiece::factory()->create();
    OrderItem::factory()->for(Order::factory()->create(['status' => 'refunded']))->for($ordered)
        ->create(['voided_at' => now()]);

    $this->get(route('art-pieces.show', $neverOrdered))
        ->assertInertia(fn ($page) => $page->where('artPiece.can_delete', true));
    $this->get(route('art-pieces.show', $ordered))
        ->assertInertia(fn ($page) => $page->where('artPiece.can_delete', false));
});
