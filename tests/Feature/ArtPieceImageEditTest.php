<?php

declare(strict_types=1);

use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * A real JPEG of the given size stored on the fake disk, attached to the piece.
 */
function storedImage(ArtPiece $piece, int $position = 0, int $width = 400, int $height = 300): ArtPieceImage
{
    $image = ArtPieceImage::factory()->for($piece)->create(['position' => $position]);
    // Keep the fake file in a variable: its temp file is removed once it's unreferenced.
    $file = UploadedFile::fake()->image('photo.jpg', $width, $height);
    Storage::disk('public')->put($image->path, file_get_contents($file->getRealPath()));

    return $image;
}

beforeEach(function () {
    Storage::fake('public');
});

test('guests cannot add, replace, rotate or remove photos', function () {
    $piece = ArtPiece::factory()->create();
    $image = storedImage($piece);

    $this->post(route('art-pieces.images.store', $piece), ['images' => [UploadedFile::fake()->image('a.jpg')]])
        ->assertRedirect(route('login'));
    $this->post(route('art-pieces.images.replace', [$piece, $image]), ['image' => UploadedFile::fake()->image('a.jpg')])
        ->assertRedirect(route('login'));
    $this->post(route('art-pieces.images.rotate', [$piece, $image]), ['degrees' => 90])
        ->assertRedirect(route('login'));
    $this->delete(route('art-pieces.images.destroy', [$piece, $image]))
        ->assertRedirect(route('login'));

    expect($image->fresh()->path)->toBe($image->path)
        ->and($piece->images()->count())->toBe(1);
});

test('added photos go after the existing ones', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    storedImage($piece, position: 0);
    storedImage($piece, position: 1);

    $this->from(route('art-pieces.show', $piece))
        ->post(route('art-pieces.images.store', $piece), [
            'images' => [UploadedFile::fake()->image('c.jpg'), UploadedFile::fake()->image('d.png')],
        ])
        ->assertRedirect(route('art-pieces.show', $piece))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => '2 photos added.']);

    $images = $piece->images()->orderBy('position')->get();
    expect($images->pluck('position')->all())->toBe([0, 1, 2, 3]);
    Storage::disk('public')->assertExists($images->pluck('path')->all());
});

test('a piece with no photos gets its first one at position 0', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();

    $this->post(route('art-pieces.images.store', $piece), ['images' => [UploadedFile::fake()->image('a.jpg')]])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Photo added.']);

    expect($piece->images()->sole()->position)->toBe(0);
});

test('adding photos can\'t take a piece past the photo limit', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    ArtPieceImage::factory()->count(18)->for($piece)->create();

    $this->post(route('art-pieces.images.store', $piece), [
        'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
    ])->assertSessionHasErrors(['images' => 'A piece can have at most 19 photos. This one has room for 1 more.']);

    expect($piece->images()->count())->toBe(18);
});

test('adding requires image files', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();

    $this->post(route('art-pieces.images.store', $piece), [])
        ->assertSessionHasErrors('images');
    $this->post(route('art-pieces.images.store', $piece), ['images' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]])
        ->assertSessionHasErrors('images.0');

    expect($piece->images()->count())->toBe(0);
});

test('replacing a photo keeps its place, stores the new file and deletes the old one', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $image = storedImage($piece, position: 3);
    $oldPath = $image->path;

    $this->post(route('art-pieces.images.replace', [$piece, $image]), ['image' => UploadedFile::fake()->image('new.png', 50, 60)])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Photo replaced.']);

    $image->refresh();
    expect($image->path)->not->toBe($oldPath)
        ->and($image->position)->toBe(3);
    Storage::disk('public')->assertExists($image->path);
    Storage::disk('public')->assertMissing($oldPath);
    expect(getimagesizefromstring(Storage::disk('public')->get($image->path))[0])->toBe(50);
});

test('replacing rejects a file that isn\'t an accepted image', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $image = storedImage($piece);

    $this->post(route('art-pieces.images.replace', [$piece, $image]), ['image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
        ->assertSessionHasErrors('image');

    expect($image->fresh()->path)->toBe($image->path);
    Storage::disk('public')->assertExists($image->path);
});

test('if saving a replaced photo fails, the new file is deleted and the old one kept', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $image = storedImage($piece);
    ArtPieceImage::updating(fn () => throw new RuntimeException('database down'));

    $this->post(route('art-pieces.images.replace', [$piece, $image]), ['image' => UploadedFile::fake()->image('new.jpg')])
        ->assertServerError();

    expect(Storage::disk('public')->allFiles())->toBe([$image->path]);
});

test('rotating right turns the photo clockwise into a new file and deletes the old one', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $image = ArtPieceImage::factory()->for($piece)->create(['position' => 2, 'path' => 'art-pieces/marked.png']);
    // 40×20, white, with a red top-left corner, to tell which way it turned.
    $marked = new Imagick;
    $marked->newImage(40, 20, new ImagickPixel('white'));
    $corner = new Imagick;
    $corner->newImage(5, 5, new ImagickPixel('red'));
    $marked->compositeImage($corner, Imagick::COMPOSITE_OVER, 0, 0);
    $marked->setImageFormat('png');
    Storage::disk('public')->put($image->path, $marked->getImageBlob());

    $this->post(route('art-pieces.images.rotate', [$piece, $image]), ['degrees' => 90])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Photo rotated.']);

    $image->refresh();
    $rotated = new Imagick;
    $rotated->readImageBlob(Storage::disk('public')->get($image->path));
    // Clockwise: 40×20 becomes 20×40, and the top-left corner moves to the top-right.
    expect([$rotated->getImageWidth(), $rotated->getImageHeight()])->toBe([20, 40])
        ->and($rotated->getImagePixelColor(18, 1)->getColorAsString())->toBe('srgb(255,0,0)')
        ->and($rotated->getImagePixelColor(1, 1)->getColorAsString())->toBe('srgb(255,255,255)')
        ->and($image->path)->not->toBe('art-pieces/marked.png')
        ->and($image->position)->toBe(2);
    Storage::disk('public')->assertMissing('art-pieces/marked.png');
});

test('rotating left turns the photo counterclockwise', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $image = storedImage($piece, width: 400, height: 300);

    $this->post(route('art-pieces.images.rotate', [$piece, $image]), ['degrees' => -90])
        ->assertSessionHasNoErrors();

    $size = getimagesizefromstring(Storage::disk('public')->get($image->fresh()->path));
    expect([$size[0], $size[1]])->toBe([300, 400]);
});

test('only a quarter turn left or right is accepted', function (int|string|null $degrees) {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $image = storedImage($piece);

    $this->post(route('art-pieces.images.rotate', [$piece, $image]), ['degrees' => $degrees])
        ->assertSessionHasErrors('degrees');

    expect($image->fresh()->path)->toBe($image->path);
    Storage::disk('public')->assertExists($image->path);
})->with([
    'half turn' => [180],
    'odd angle' => [45],
    'missing' => [null],
    'text' => ['right'],
]);

test('removing a photo deletes its row and file and leaves the others', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $keep = storedImage($piece, position: 0);
    $remove = storedImage($piece, position: 1);

    $this->delete(route('art-pieces.images.destroy', [$piece, $remove]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Photo removed.']);

    expect($piece->images()->pluck('id')->all())->toBe([$keep->id]);
    Storage::disk('public')->assertMissing($remove->path);
    Storage::disk('public')->assertExists($keep->path);
});

test('a photo can only be edited through its own piece', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $otherImage = storedImage(ArtPiece::factory()->create());

    $this->post(route('art-pieces.images.replace', [$piece, $otherImage]), ['image' => UploadedFile::fake()->image('a.jpg')])
        ->assertNotFound();
    $this->post(route('art-pieces.images.rotate', [$piece, $otherImage]), ['degrees' => 90])
        ->assertNotFound();
    $this->delete(route('art-pieces.images.destroy', [$piece, $otherImage]))
        ->assertNotFound();

    expect($otherImage->fresh())->not->toBeNull();
    Storage::disk('public')->assertExists($otherImage->path);
});

test('the piece page receives the upload limits for adding photos', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();

    $this->get(route('art-pieces.show', $piece))
        ->assertInertia(fn ($page) => $page->where('imageUploadLimits.max_images', 19));
});
