<?php

declare(strict_types=1);

use App\Models\ArtPiece;
use App\Models\Series;
use App\Models\User;
use App\Services\ArtPieceImageFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('storing an art piece uploads its images in order and flashes a success toast', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create());

    $response = $this->from(route('dashboard'))->post(route('art-pieces.store'), [
        'price' => '49.99',
        'description' => 'Study of a barn owl.',
        'images' => [
            UploadedFile::fake()->image('front.jpg'),
            UploadedFile::fake()->image('back.png'),
        ],
    ]);

    $response->assertRedirect(route('dashboard'));
    $response->assertInertiaFlash('toast', [
        'type' => 'success',
        'message' => 'Art piece added.',
    ]);

    $piece = ArtPiece::with(['images' => fn ($query) => $query->orderBy('position')])->firstOrFail();
    expect($piece->price_cents)->toBe(4999);
    expect($piece->images->pluck('position')->all())->toBe([0, 1]);
    expect($piece->images[0]->path)->toStartWith('art-pieces/')->toEndWith('.jpg');
    expect($piece->images[1]->path)->toStartWith('art-pieces/')->toEndWith('.png');
    Storage::disk('public')->assertExists($piece->images->pluck('path')->all());
});

test('uploaded images are deleted when saving the art piece fails', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create());
    DB::listen(function ($query) {
        if (str_starts_with($query->sql, 'insert into "art_piece_images"')) {
            throw new RuntimeException('Simulated database failure.');
        }
    });

    $this->post(route('art-pieces.store'), [
        'price' => '49.99',
        'images' => [UploadedFile::fake()->image('front.jpg')],
    ])->assertServerError();

    expect(ArtPiece::count())->toBe(0);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('already stored images are deleted when a later image fails to store', function () {
    $disk = Storage::fake('public');
    $this->actingAs(User::factory()->create());

    $storeAttempts = 0;
    $failingDisk = Mockery::mock($disk)->makePartial();
    $failingDisk->shouldReceive('putFileAs')->andReturnUsing(
        function (...$arguments) use ($disk, &$storeAttempts) {
            return ++$storeAttempts === 2 ? false : $disk->putFileAs(...$arguments);
        },
    );
    Storage::set('public', $failingDisk);

    $this->post(route('art-pieces.store'), [
        'price' => '49.99',
        'images' => [
            UploadedFile::fake()->image('front.jpg'),
            UploadedFile::fake()->image('back.jpg'),
        ],
    ])->assertServerError();

    expect($storeAttempts)->toBe(2);
    expect(ArtPiece::count())->toBe(0);
    expect($disk->allFiles())->toBe([]);
});

test('guests cannot store an art piece', function () {
    Storage::fake('public');

    $this->post(route('art-pieces.store'), [
        'price' => '49.99',
        'images' => [UploadedFile::fake()->image('front.jpg')],
    ])->assertRedirect(route('login'));

    expect(ArtPiece::count())->toBe(0);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('users with an unverified email cannot store an art piece', function () {
    $this->actingAs(User::factory()->unverified()->create());

    $this->post(route('art-pieces.store'), ['price' => '49.99'])
        ->assertRedirect(route('verification.notice'));

    expect(ArtPiece::count())->toBe(0);
});

test('up to 19 images totalling up to 80 MB are accepted', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create());

    $images = [
        ...array_fill(0, 7, UploadedFile::fake()->image('large.jpg')->size(10 * 1024)),
        ...array_fill(0, 12, UploadedFile::fake()->image('small.jpg')),
    ];

    $this->post(route('art-pieces.store'), ['price' => '49.99', 'images' => $images])
        ->assertSessionHasNoErrors();

    expect(ArtPiece::firstOrFail()->images()->count())->toBe(19);
});

test('images over the total size budget are rejected with a message naming the limit', function () {
    $this->actingAs(User::factory()->create());

    $this->from(route('dashboard'))
        ->post(route('art-pieces.store'), [
            'price' => '49.99',
            'images' => array_fill(0, 9, UploadedFile::fake()->image('a.jpg')->size(10 * 1024)),
        ])
        ->assertSessionHasErrors(['images' => 'The images may not total more than 80 MB.']);
});

test('storing an art piece without a description saves an empty string', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('art-pieces.store'), ['price' => '10'])
        ->assertSessionHasNoErrors();

    expect(ArtPiece::firstOrFail()->description)->toBe('');
});

test('adding a piece saves the description, up to the limit, and the extended description', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('art-pieces.store'), [
        'price' => '10',
        'description' => str_repeat('a', ArtPiece::DESCRIPTION_MAX),
        'extended_description' => 'Pencil notes in the margin.',
    ])->assertSessionHasNoErrors();

    expect(ArtPiece::firstOrFail())
        ->description->toBe(str_repeat('a', 150))
        ->extended_description->toBe('Pencil notes in the margin.');
});

test('invalid art piece input is rejected with validation errors', function (array $input, string $errorField) {
    $this->actingAs(User::factory()->create());

    $valid = ['price' => '49.99'];

    $this->from(route('dashboard'))
        ->post(route('art-pieces.store'), array_merge($valid, $input))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors($errorField);

    expect(ArtPiece::count())->toBe(0);
})->with([
    'missing price' => [['price' => ''], 'price'],
    'non-numeric price' => [['price' => 'abc'], 'price'],
    'zero price' => [['price' => '0'], 'price'],
    'too many decimals' => [['price' => '1.999'], 'price'],
    'description over the card\'s limit' => [['description' => str_repeat('a', 151)], 'description'],
    'extended description over 5,000' => [['extended_description' => str_repeat('a', 5001)], 'extended_description'],
    'image that is not a file' => [['images' => ['https://example.com/a.jpg']], 'images.0'],
    'disallowed file type' => [['images' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]], 'images.0'],
    'svg image' => [['images' => [UploadedFile::fake()->create('logo.svg', 1, 'image/svg+xml')]], 'images.0'],
    'image over 10 MB' => [['images' => [UploadedFile::fake()->image('huge.jpg')->size(10 * 1024 + 1)]], 'images.0'],
    'more than 19 images' => [['images' => array_fill(0, 20, UploadedFile::fake()->image('a.jpg'))], 'images'],
    'rotation that is not a quarter turn' => [['rotations' => [45]], 'rotations.0'],
    'rotation that is not a number' => [['rotations' => ['left']], 'rotations.0'],
]);

test('a rejected photo is named by its place in the list, not its array key', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('art-pieces.store'), [
            'price' => '10',
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')],
        ])
        ->assertSessionHasErrors(['images.1' => 'The photo 2 field must be a file of type: jpg, jpeg, png, webp.']);
});

/**
 * A JPEG the way a phone saves it: EXIF with GPS coordinates and an
 * orientation tag saying "rotate 90° to display". 40×20 pixels as stored.
 */
function phonePhotoWithGps(): string
{
    $canvas = imagecreatetruecolor(40, 20);
    ob_start();
    imagejpeg($canvas);
    $jpeg = (string) ob_get_clean();

    /*
     * TIFF (little-endian): IFD0 = Orientation 6 + pointer to the GPS IFD;
     * GPS IFD = latitude ref "N" + latitude (3 rationals: 45° 31' 0").
     */
    $entry = fn (int $tag, int $type, int $count, string $value): string => pack('vvV', $tag, $type, $count).str_pad($value, 4, "\0");
    $ifd0 = pack('v', 2).$entry(0x0112, 3, 1, pack('v', 6)).$entry(0x8825, 4, 1, pack('V', 38)).pack('V', 0);
    $gps = pack('v', 2).$entry(0x0001, 2, 2, "N\0").$entry(0x0002, 5, 3, pack('V', 68)).pack('V', 0);
    $tiff = 'II'.pack('vV', 42, 8).$ifd0.$gps.pack('V6', 45, 1, 31, 1, 0, 1);
    $app1 = "\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\0\0".$tiff;

    return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
}

test('uploaded photos lose their GPS location and other metadata, but keep their rotation', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create());
    $photo = UploadedFile::fake()->createWithContent('IMG_0001.jpg', phonePhotoWithGps());
    expect(exif_read_data($photo->getRealPath()))->toHaveKey('GPSLatitude');

    $this->post(route('art-pieces.store'), ['price' => '10', 'images' => [$photo]])->assertSessionHasNoErrors();

    $stored = Storage::disk('public')->path(ArtPiece::firstOrFail()->images()->value('path'));
    $exif = @exif_read_data($stored) ?: [];
    [$width, $height] = getimagesize($stored);
    expect($exif)->not->toHaveKey('GPSLatitude')
        ->and($exif)->not->toHaveKey('Orientation')
        ->and([$width, $height])->toBe([20, 40]);
});

test('photos turned in the upload dialog are saved turned, with turned copies', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create());

    $this->post(route('art-pieces.store'), [
        'price' => '10',
        'images' => [
            UploadedFile::fake()->image('turned.jpg', 400, 300),
            UploadedFile::fake()->image('upside-down.jpg', 400, 300),
            UploadedFile::fake()->image('as-is.jpg', 400, 300),
        ],
        'rotations' => [90, 180, 0],
    ])->assertSessionHasNoErrors();

    $disk = Storage::disk('public');
    $size = fn (string $path): array => array_slice(getimagesizefromstring($disk->get($path)), 0, 2);
    $paths = ArtPiece::sole()->images()->orderBy('position')->pluck('path');

    expect($size($paths[0]))->toBe([300, 400])
        ->and($size(ArtPieceImageFiles::sizedPath($paths[0], 'thumbnail')))->toBe([300, 400])
        ->and($size($paths[1]))->toBe([400, 300])
        ->and($size($paths[2]))->toBe([400, 300]);
});

test('a photo turned clockwise keeps its corners in the right place', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create());
    // 40×20, white, with a red top-left corner, to tell which way it turned.
    $marked = new Imagick;
    $marked->newImage(40, 20, new ImagickPixel('white'));
    $corner = new Imagick;
    $corner->newImage(5, 5, new ImagickPixel('red'));
    $marked->compositeImage($corner, Imagick::COMPOSITE_OVER, 0, 0);
    $marked->setImageFormat('png');
    $file = UploadedFile::fake()->createWithContent('marked.png', $marked->getImageBlob());

    $this->post(route('art-pieces.store'), ['price' => '10', 'images' => [$file], 'rotations' => [90]])
        ->assertSessionHasNoErrors();

    $saved = new Imagick;
    $saved->readImageBlob(Storage::disk('public')->get(ArtPiece::sole()->images()->sole()->path));
    // Clockwise: the top-left corner moves to the top-right.
    expect([$saved->getImageWidth(), $saved->getImageHeight()])->toBe([20, 40])
        ->and($saved->getImagePixelColor(18, 1)->getColorAsString())->toBe('srgb(255,0,0)')
        ->and($saved->getImagePixelColor(1, 1)->getColorAsString())->toBe('srgb(255,255,255)');
});

test('adding a piece builds its name from the show and description, not the characters; a typed name is ignored', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('art-pieces.store'), ['name' => 'Typed title', 'price' => '10', 'series' => 'The Simpsons', 'description' => 'The family on the couch.', 'characters' => ['Marge', 'Bart']])
        ->assertSessionHasNoErrors();

    expect(ArtPiece::sole()->name)->toBe('The Simpsons: The family on the couch');
});

test('the title migration moves each old title into the description, once, and builds the name', function () {
    $simpsons = Series::factory()->create(['name' => 'The Simpsons']);
    $titled = ArtPiece::factory()->for($simpsons)->create(['name' => 'Large scene, 1990', 'description' => 'Featuring Homer']);
    $titled->syncCharacterNames(['Homer']);
    $already = ArtPiece::factory()->create(['name' => 'Production art', 'description' => 'Production art from the movie', 'series_id' => null]);
    $empty = ArtPiece::factory()->create(['name' => 'Cool art', 'description' => '', 'series_id' => null]);

    (require database_path('migrations/2026_12_29_035113_move_art_piece_titles_into_descriptions.php'))->up();

    expect($titled->fresh())->name->toBe('The Simpsons: Homer')->description->toBe("Large scene, 1990\nFeaturing Homer")
        ->and($already->fresh())->name->toBe('Untitled piece')->description->toBe('Production art from the movie')
        ->and($empty->fresh())->name->toBe('Untitled piece')->description->toBe('Cool art');
});
