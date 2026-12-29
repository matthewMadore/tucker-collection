<?php

declare(strict_types=1);

use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
 * Tests that need data visible to other processes (e.g. two concurrent
 * checkouts). RefreshDatabase hides each test's data inside an uncommitted
 * transaction; truncation commits it and cleans up afterwards.
 */
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Integration');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * The page's image preload hints, as attribute lists.
 *
 * @return list<array<string, string>>
 */
function preloadHints(string $html): array
{
    preg_match_all('/<link rel="preload" as="image"([^>]*)>/', $html, $links);

    return array_map(function (string $attributes): array {
        preg_match_all('/([a-z]+)="([^"]*)"/', $attributes, $pairs);

        return array_combine($pairs[1], array_map(html_entity_decode(...), $pairs[2]));
    }, $links[1]);
}

/**
 * The piece ids a page lists, in order: the gallery (home) or the
 * dashboard, with these query parameters (filters, sort).
 *
 * @param  array<string, string>  $query
 * @return list<int>
 */
function listedPieceIds(string $routeName, array $query = []): array
{
    return collect(test()->get(route($routeName, $query))->viewData('page')['props']['artPieces']['data'])->pluck('id')->all();
}

/**
 * A photo row whose original file is really on the (faked) public disk,
 * with no smaller copies yet (like one uploaded before copies existed).
 */
function storedPhoto(ArtPiece $piece, int $position = 0, int $width = 400, int $height = 300): ArtPieceImage
{
    $image = ArtPieceImage::factory()->for($piece)->create(['position' => $position]);
    // Keep the fake file in a variable: its temp file is removed once it's unreferenced.
    $file = UploadedFile::fake()->image('photo.jpg', $width, $height);
    Storage::disk('public')->put($image->path, (string) file_get_contents($file->getRealPath()));

    return $image;
}
