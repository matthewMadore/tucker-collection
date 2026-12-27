<?php

declare(strict_types=1);

use App\Data\GalleryCard;
use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\User;
use App\Services\ArtPieceImageFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * The width and height of a stored image.
 *
 * @return array{int, int}
 */
function storedImageSize(string $path): array
{
    $size = getimagesizefromstring(Storage::disk('public')->get($path));

    return [$size[0], $size[1]];
}

/**
 * A photo row whose original file exists, with no smaller copies yet (like
 * one uploaded before copies existed).
 */
function photoWithoutSizes(ArtPiece $piece, int $width = 400, int $height = 300): ArtPieceImage
{
    $image = ArtPieceImage::factory()->for($piece)->create();
    // Keep the fake file in a variable: its temp file is removed once it's unreferenced.
    $file = UploadedFile::fake()->image('photo.jpg', $width, $height);
    Storage::disk('public')->put($image->path, file_get_contents($file->getRealPath()));

    return $image;
}

beforeEach(function () {
    Storage::fake('public');
});

test('an uploaded photo gets small, medium, thumbnail and large WebP copies, and the pages show them', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create(['status' => 'published']);

    $this->post(route('art-pieces.images.store', $piece), ['images' => [UploadedFile::fake()->image('big.jpg', 3000, 2000)]])
        ->assertSessionHasNoErrors();

    $image = $piece->images()->sole();
    $small = ArtPieceImageFiles::sizedPath($image->path, 'small');
    $medium = ArtPieceImageFiles::sizedPath($image->path, 'medium');
    $thumbnail = ArtPieceImageFiles::sizedPath($image->path, 'thumbnail');
    $large = ArtPieceImageFiles::sizedPath($image->path, 'large');
    $disk = Storage::disk('public');

    expect(storedImageSize($small))->toBe([320, 213])
        ->and(storedImageSize($medium))->toBe([600, 400])
        ->and(storedImageSize($thumbnail))->toBe([1200, 800])
        ->and(storedImageSize($large))->toBe([2000, 1333])
        ->and(storedImageSize($image->path))->toBe([3000, 2000])
        ->and(getimagesizefromstring($disk->get($large))['mime'])->toBe('image/webp');

    $this->get(route('home'))->assertInertia(fn ($page) => $page
        ->where('artPieces.data.0.cover_image_url', $disk->url($thumbnail))
        // The card's choices for the browser: the medium and thumbnail copies.
        ->where('artPieces.data.0.cover_srcset', $disk->url($medium).' 600w, '.$disk->url($thumbnail).' 1200w'));

    $this->get($piece->publicUrl())->assertInertia(fn ($page) => $page
        ->where('artPiece.images.0', [
            'id' => $image->id,
            'url' => $disk->url($large),
            'small_url' => $disk->url($small),
            'thumbnail_url' => $disk->url($thumbnail),
            'original_url' => $disk->url($image->path),
        ]));
});

test('a photo smaller than a size is copied at its own size, not enlarged', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();

    $this->post(route('art-pieces.images.store', $piece), ['images' => [UploadedFile::fake()->image('small.png', 400, 300)]]);

    $path = $piece->images()->sole()->path;
    expect(storedImageSize(ArtPieceImageFiles::sizedPath($path, 'thumbnail')))->toBe([400, 300])
        ->and(storedImageSize(ArtPieceImageFiles::sizedPath($path, 'large')))->toBe([400, 300]);
});

test('rotating makes rotated copies of the new file and deletes the old copies', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $this->post(route('art-pieces.images.store', $piece), ['images' => [UploadedFile::fake()->image('wide.jpg', 400, 300)]]);
    $image = $piece->images()->sole();
    $oldPath = $image->path;

    $this->post(route('art-pieces.images.rotate', [$piece, $image]), ['degrees' => 90])->assertSessionHasNoErrors();

    $newPath = $image->refresh()->path;
    expect(storedImageSize(ArtPieceImageFiles::sizedPath($newPath, 'thumbnail')))->toBe([300, 400]);
    Storage::disk('public')->assertMissing([
        ArtPieceImageFiles::sizedPath($oldPath, 'thumbnail'),
        ArtPieceImageFiles::sizedPath($oldPath, 'large'),
    ]);
});

test('replacing a photo makes copies of the new file and deletes the old copies', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $this->post(route('art-pieces.images.store', $piece), ['images' => [UploadedFile::fake()->image('old.jpg')]]);
    $image = $piece->images()->sole();
    $oldPath = $image->path;

    $this->post(route('art-pieces.images.replace', [$piece, $image]), ['image' => UploadedFile::fake()->image('new.png', 50, 60)]);

    $newPath = $image->refresh()->path;
    expect(storedImageSize(ArtPieceImageFiles::sizedPath($newPath, 'large')))->toBe([50, 60]);
    Storage::disk('public')->assertMissing(ArtPieceImageFiles::sizedPath($oldPath, 'large'));
});

test('removing a photo or its piece deletes its copies too', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    $this->post(route('art-pieces.images.store', $piece), ['images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]]);
    [$first, $second] = $piece->images()->orderBy('position')->get()->all();

    $this->delete(route('art-pieces.images.destroy', [$piece, $first]));
    expect(Storage::disk('public')->allFiles())->toEqualCanonicalizing([
        $second->path,
        ArtPieceImageFiles::sizedPath($second->path, 'small'),
        ArtPieceImageFiles::sizedPath($second->path, 'medium'),
        ArtPieceImageFiles::sizedPath($second->path, 'thumbnail'),
        ArtPieceImageFiles::sizedPath($second->path, 'large'),
    ]);

    $this->delete(route('art-pieces.destroy', $piece));
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('if making the copies fails, the upload fails and leaves no files', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create();
    // The original saves; writing its smaller copy fails (a full disk,
    // say), so the copies step throws partway through.
    $disk = Storage::disk('public');
    $failingDisk = Mockery::mock($disk)->makePartial();
    $failingDisk->shouldReceive('put')->andReturnFalse();
    Storage::set('public', $failingDisk);

    $this->post(route('art-pieces.images.store', $piece), ['images' => [UploadedFile::fake()->image('a.jpg')]])
        ->assertServerError();

    expect($piece->images()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('app:make-photo-sizes makes copies only for photos missing them', function () {
    $piece = ArtPiece::factory()->create();
    $missing = photoWithoutSizes($piece, 1600, 1200);
    $done = photoWithoutSizes($piece);
    app(ArtPieceImageFiles::class)->makeSizes($done->path);
    $doneThumbnail = ArtPieceImageFiles::sizedPath($done->path, 'thumbnail');
    Storage::disk('public')->put($doneThumbnail, 'already made');

    $this->artisan('app:make-photo-sizes')
        ->expectsOutput('Made copies for 1 photo(s).')
        ->assertSuccessful();

    expect(storedImageSize(ArtPieceImageFiles::sizedPath($missing->path, 'thumbnail')))->toBe([1200, 900])
        ->and(Storage::disk('public')->get($doneThumbnail))->toBe('already made');

    $this->artisan('app:make-photo-sizes', ['--all' => true])
        ->expectsOutput('Made copies for 2 photo(s).')
        ->assertSuccessful();

    expect(storedImageSize($doneThumbnail))->toBe([400, 300]);
});

test('app:make-photo-sizes reports a photo whose file is missing and fails', function () {
    $image = ArtPieceImage::factory()->for(ArtPiece::factory())->create(['path' => 'art-pieces/gone.jpg']);

    $this->artisan('app:make-photo-sizes')
        ->expectsOutput("Photo {$image->id}: its file art-pieces/gone.jpg is missing.")
        ->expectsOutput('Made copies for 0 photo(s).')
        ->assertFailed();
});

test('a card offers no choices until its copies are made, and falls back to one image', function () {
    $piece = ArtPiece::factory()->create(['status' => 'published']);
    photoWithoutSizes($piece);

    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('artPieces.data.0.cover_srcset', ''));
});

test('the gallery\'s preload hint offers the same choices as the card, so one copy is fetched', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create(['status' => 'published']);
    $this->post(route('art-pieces.images.store', $piece), ['images' => [UploadedFile::fake()->image('big.jpg', 3000, 2000)]]);
    $card = GalleryCard::fromArtPiece($piece->load('images'));

    expect(preloadHints($this->get(route('home'))->getContent()))->toBe([[
        'href' => $card->coverImageUrl,
        'imagesrcset' => $card->coverSrcset,
        'imagesizes' => GalleryCard::IMAGE_SIZES,
        'fetchpriority' => 'high',
    ]]);
});
