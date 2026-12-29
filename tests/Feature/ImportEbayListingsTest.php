<?php

declare(strict_types=1);

use App\Enums\ArtPieceStatus;
use App\Models\ArtPiece;
use App\Models\Series;

/**
 * A Seller Hub "All active listings" report with these listings, saved to
 * a temporary file; returns its path.
 *
 * @param  list<array{string, string, string}>  $listings  item number, title, price
 */
function ebayReport(array $listings): string
{
    $lines = ["\u{FEFF}Item number,Title,Variation details,Custom label (SKU),Available quantity,Format,Currency,Start price,Current price"];
    foreach ($listings as [$item, $title, $price]) {
        $lines[] = "\"{$item}\",\"{$title}\",,,\"1\",\"FIXED_PRICE\",\"USD\",{$price},{$price}";
    }

    $path = tempnam(sys_get_temp_dir(), 'ebay');
    file_put_contents($path, implode("\r\n", $lines)."\r\n");

    return $path;
}

test('listings become drafts with the eBay price, title as description, the show, and the item number', function () {
    $report = ebayReport([
        ['276219714830', 'Original Hey Arnold production art, storyboard, Tuck Tucker', '175.0'],
        ['276219714831', 'Original Simpsons production art, storyboard, Vintage Bart Simpson', '225.5'],
        ['276219714832', 'Vintage Zorro Metal Lunchbox, Aladdin', '65.0'],
    ]);

    $this->artisan('app:import-ebay-listings', ['file' => $report])
        ->expectsOutputToContain('Imported 3 as drafts; 0 already imported, skipped.')
        ->assertSuccessful();

    $pieces = ArtPiece::with('series')->get()->keyBy('ebay_item_number');
    expect($pieces['276219714830'])
        ->status->toBe(ArtPieceStatus::Draft)
        ->price_cents->toBe(17500)
        ->description->toBe('Original Hey Arnold production art, storyboard, Tuck Tucker')
        ->name->toBe('Hey Arnold!')
        ->and($pieces['276219714830']->series->name)->toBe('Hey Arnold!')
        ->and($pieces['276219714831'])->price_cents->toBe(22550)->name->toBe('The Simpsons')
        ->and($pieces['276219714832'])->series_id->toBeNull()->name->toBe('Untitled piece');
});

test('running it again skips listings already imported', function () {
    $report = ebayReport([['1001', 'Original SpongeBob production art', '100']]);

    $this->artisan('app:import-ebay-listings', ['file' => $report])->assertSuccessful();
    $this->artisan('app:import-ebay-listings', ['file' => $report])
        ->expectsOutputToContain('Imported 0 as drafts; 1 already imported, skipped.')
        ->assertSuccessful();

    expect(ArtPiece::count())->toBe(1)
        ->and(Series::where('name', 'SpongeBob SquarePants')->count())->toBe(1);
});

test('a dry run says what it would import and saves nothing', function () {
    $report = ebayReport([['1001', 'Original Ren And Stimpy production art', '150']]);

    $this->artisan('app:import-ebay-listings', ['file' => $report, '--dry-run' => true])
        ->expectsOutputToContain('Would import 1 as drafts')
        ->expectsOutputToContain('Ren & Stimpy: 1')
        ->assertSuccessful();

    expect(ArtPiece::count())->toBe(0)->and(Series::count())->toBe(0);
});

test('pieces already on the site whose old title is an eBay title are listed as possible duplicates, with both prices', function () {
    ArtPiece::factory()->create(['description' => "Original Simpsons production art\nFeaturing Homer", 'price_cents' => 29500]);
    $report = ebayReport([['2002', 'Original Simpsons production art', '275.0']]);

    $this->artisan('app:import-ebay-listings', ['file' => $report, '--dry-run' => true])
        ->expectsOutputToContain('1 pieces already on the site have an eBay title as their description')
        ->expectsOutputToContain('$295.00')
        ->expectsOutputToContain('2002 ($275.00)')
        ->assertSuccessful();
});

test('a file without the report\'s columns is refused', function () {
    $path = tempnam(sys_get_temp_dir(), 'ebay');
    file_put_contents($path, "Name,Cost\nOwl,10\n");

    $this->artisan('app:import-ebay-listings', ['file' => $path])
        ->expectsOutputToContain('doesn\'t look like the "All active listings" report')
        ->assertFailed();

    expect(ArtPiece::count())->toBe(0);
});

test('listings that fail the add form\'s rules are skipped and named; the rest import', function () {
    $report = ebayReport([
        ['3001', 'Original SpongeBob production art', '0'],
        ['3002', 'Original SpongeBob production art', '2000000'],
        ['3003', str_repeat('x', 5001), '100'],
        ['3004', 'Original Simpsons production art', '120.00'],
    ]);

    $this->artisan('app:import-ebay-listings', ['file' => $report])
        ->expectsOutputToContain('Imported 1 as drafts')
        ->expectsOutputToContain('3 listings skipped, failing the add form\'s rules')
        ->expectsOutputToContain('The price field must be at least 0.01.')
        ->expectsOutputToContain('The price field must not be greater than 1000000.')
        ->expectsOutputToContain('The title field must not be greater than 5000 characters.')
        ->assertSuccessful();

    expect(ArtPiece::pluck('ebay_item_number')->all())->toBe(['3004']);
});
