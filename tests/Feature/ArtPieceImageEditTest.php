<?php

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

test('guests cannot add, replace, crop or remove photos', function () {
    $piece = ArtPiece::factory()->create();
    $image = storedImage($piece);

    $this->post(route('art-pieces.images.store', $piece), ['images' => [UploadedFile::fake()->image('a.jpg')]])
        ->assertRedirect(route('login'));
    $this->post(route('art-pieces.images.replace', [$piece, $image]), ['image' => UploadedFile::fake()->image('a.jpg')])
        ->assertRedirect(route('login'));
    $this->post(route('art-pieces.images.crop', [$piece, $image]), ['x' => 0, 'y' => 0, 'width' => 100, 'height' => 100])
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

test('cropping saves a new file of exactly the crop size and deletes the old one', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $image = storedImage($piece, position: 2, width: 400, height: 300);
    $oldPath = $image->path;

    $this->post(route('art-pieces.images.crop', [$piece, $image]), ['x' => 50, 'y' => 40, 'width' => 200, 'height' => 120])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Photo cropped.']);

    $image->refresh();
    $size = getimagesizefromstring(Storage::disk('public')->get($image->path));
    expect([$size[0], $size[1]])->toBe([200, 120])
        ->and($image->path)->not->toBe($oldPath)
        ->and($image->position)->toBe(2);
    Storage::disk('public')->assertMissing($oldPath);
});

test('a crop box outside the photo is rejected', function (array $box, string $field) {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $image = storedImage($piece, width: 400, height: 300);

    $this->post(route('art-pieces.images.crop', [$piece, $image]), $box)
        ->assertSessionHasErrors($field);

    expect($image->fresh()->path)->toBe($image->path);
    Storage::disk('public')->assertExists($image->path);
})->with([
    'too wide' => [['x' => 300, 'y' => 0, 'width' => 200, 'height' => 100], 'crop'],
    'too tall' => [['x' => 0, 'y' => 250, 'width' => 100, 'height' => 100], 'crop'],
    'negative' => [['x' => -1, 'y' => 0, 'width' => 100, 'height' => 100], 'x'],
    'too small' => [['x' => 0, 'y' => 0, 'width' => 5, 'height' => 100], 'width'],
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
    $this->post(route('art-pieces.images.crop', [$piece, $otherImage]), ['x' => 0, 'y' => 0, 'width' => 100, 'height' => 100])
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
