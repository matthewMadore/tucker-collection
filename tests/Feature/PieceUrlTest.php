<?php

declare(strict_types=1);

use App\Models\ArtPiece;
use App\Models\ArtPieceImage;

test('a piece\'s public URL has its number and its name in lowercase words', function () {
    $piece = ArtPiece::factory()->create(['name' => 'Extended scene- Sideshow Bob, The Simpsons!']);

    expect($piece->publicUrl())->toBe("/art/{$piece->id}/extended-scene-sideshow-bob-the-simpsons");
});

test('a long name is cut at a whole word, and a name with no letters has no words', function () {
    $long = ArtPiece::factory()->make(['name' => str_repeat('storyboard ', 12)]);
    $symbols = ArtPiece::factory()->create(['name' => '!!!']);

    expect($long->slug())->toHaveLength(76)
        ->and($long->slug())->toEndWith('storyboard')
        ->and($symbols->publicUrl())->toBe("/art/{$symbols->id}");
});

test('the number alone, or old words after a rename, redirect to the current URL, keeping ?photo', function () {
    $piece = ArtPiece::factory()->create(['name' => 'Owl', 'status' => 'published']);

    $this->get("/art/{$piece->id}")->assertMovedPermanently()->assertRedirect("/art/{$piece->id}/owl");
    $this->get("/art/{$piece->id}/old-name?photo=2")->assertMovedPermanently()->assertRedirect("/art/{$piece->id}/owl?photo=2");
    $this->get("/art/{$piece->id}/owl")->assertOk();
});

test('a draft is not found, and its name is never revealed by a redirect', function () {
    $draft = ArtPiece::factory()->create(['name' => 'Secret Project', 'status' => 'draft']);

    $this->get("/art/{$draft->id}")->assertNotFound();
    $this->get("/art/{$draft->id}/secret-project")->assertNotFound();
});

test('?photo= opens on that photo; out of range opens the cover', function (string $photo, int $index) {
    $piece = ArtPiece::factory()->create(['name' => 'Owl', 'status' => 'published']);
    ArtPieceImage::factory()->count(3)->for($piece)->sequence(['position' => 0], ['position' => 1], ['position' => 2])->create();

    $this->get($piece->publicUrl().'?photo='.$photo)
        ->assertInertia(fn ($page) => $page->where('initialPhotoIndex', $index));
})->with([
    'the third' => ['3', 2],
    'the first' => ['1', 0],
    'past the end' => ['9', 0],
    'zero' => ['0', 0],
    'not a number' => ['cover', 0],
]);

test('gallery cards link to each piece\'s URL', function () {
    $piece = ArtPiece::factory()->create(['name' => 'Owl', 'status' => 'published']);

    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('artPieces.data.0.url', "/art/{$piece->id}/owl"));
});
