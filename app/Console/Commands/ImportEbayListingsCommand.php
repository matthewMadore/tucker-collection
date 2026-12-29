<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Concerns\ArtPieceDetailRules;
use App\Enums\ArtPieceStatus;
use App\Models\ArtPiece;
use App\Models\Series;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Brings eBay listings over as draft pieces, from Seller Hub's "All active
 * listings" report (Reports > Downloads, CSV). Each becomes a draft with
 * the eBay price, the eBay title as its description, the show when the
 * title names one (SHOWS), and the eBay item number, so nothing is public
 * until it's checked, photos are added and it's published. Listings
 * already imported (same item number) are skipped, so it's safe to run
 * again. Then it lists pieces already on the site whose old title matches
 * an eBay title, with both prices, to find duplicates.
 *
 * On the server the CSV comes in on standard input:
 * docker compose -f compose.prod.yaml exec -T app php artisan app:import-ebay-listings - < listings.csv
 */
#[Signature('app:import-ebay-listings {file : the CSV, or - to read it from standard input} {--dry-run : show what would happen without saving anything}')]
#[Description('Import eBay active listings (Seller Hub CSV) as draft art pieces')]
final class ImportEbayListingsCommand extends Command
{
    use ArtPieceDetailRules;

    /**
     * Shows recognised in eBay titles (pattern => the show's name here).
     *
     * @var array<string, string>
     */
    private const array SHOWS = [
        '/sponge\s*bob/i' => 'SpongeBob SquarePants',
        '/hey\s*arnold/i' => 'Hey Arnold!',
        '/simpsons?\b/i' => 'The Simpsons',
        '/ren\s*(and|&)\s*stimpy/i' => 'Ren & Stimpy',
    ];

    /**
     * Listings that failed the rules: item number, title, problems.
     *
     * @var list<array{string, string, string}>
     */
    private array $rejected = [];

    /** The report's columns this needs. */
    private const array REQUIRED_COLUMNS = ['Item number', 'Title', 'Current price', 'Currency'];

    public function handle(): int
    {
        $csv = $this->read($this->argument('file'));

        if ($csv === null) {
            $this->error('Could not read the CSV.');

            return self::FAILURE;
        }

        $rows = $this->rows($csv);

        if ($rows === null) {
            $this->error('This doesn\'t look like the "All active listings" report: it needs the columns '.implode(', ', self::REQUIRED_COLUMNS).'.');

            return self::FAILURE;
        }

        $known = ArtPiece::whereNotNull('ebay_item_number')->pluck('ebay_item_number')->all();
        $new = array_values(array_filter($rows, fn (array $row): bool => ! in_array($row['item'], $known, true)));
        $skipped = count($rows) - count($new);
        $dryRun = $this->option('dry-run');

        if (! $dryRun) {
            // Reversed: each new piece goes to the front of the unranked, so
            // the report's first listing ends up first.
            DB::transaction(function () use ($new): void {
                foreach (array_reverse($new) as $row) {
                    $this->import($row);
                }
            });
        }

        $shows = collect($new)->countBy(fn (array $row): string => $row['show'] ?? '(no show found)');
        $this->info(($dryRun ? 'Would import' : 'Imported').' '.count($new).' as drafts; '.$skipped.' already imported, skipped.');
        foreach ($shows->sortDesc() as $show => $count) {
            $this->line("  {$show}: {$count}");
        }

        if ($this->rejected !== []) {
            $this->newLine();
            $this->warn(count($this->rejected).' listings skipped, failing the add form\'s rules:');
            $this->table(['eBay item', 'Title', 'Problem'], $this->rejected);
        }

        $this->reportDuplicates($rows);

        return self::SUCCESS;
    }

    private function read(string $file): ?string
    {
        $contents = $file === '-' ? stream_get_contents(STDIN) : (is_readable($file) ? file_get_contents($file) : false);

        return is_string($contents) && $contents !== '' ? $contents : null;
    }

    /**
     * The listings, or null when the columns aren't the report's.
     *
     * @return ?list<array{item: string, title: string, price_cents: int, currency: string, show: ?string}>
     */
    private function rows(string $csv): ?array
    {
        $split = preg_split('/\r\n|\n|\r/', Str::after($csv, "\u{FEFF}"));
        $lines = array_values(array_filter($split === false ? [] : $split, fn (string $line): bool => trim($line) !== ''));
        $header = str_getcsv($lines[0] ?? '', escape: '');

        if (array_diff(self::REQUIRED_COLUMNS, $header) !== []) {
            return null;
        }

        $rows = [];
        foreach (array_slice($lines, 1) as $line) {
            $cells = str_getcsv($line, escape: '');
            $value = function (string $column) use ($cells, $header): string {
                $index = array_search($column, $header, true);

                return $index === false ? '' : trim($cells[$index] ?? '');
            };
            $title = $value('Title');
            $item = $value('Item number');
            $problems = $this->problems($item, $title, $value('Current price'));

            if ($problems !== []) {
                $this->rejected[] = [$item === '' ? '(none)' : $item, Str::limit($title, 50), implode(' ', $problems)];

                continue;
            }

            $rows[] = [
                'item' => $item,
                'title' => $title,
                'price_cents' => (int) round((float) $value('Current price') * 100),
                'currency' => $value('Currency') === '' ? 'USD' : $value('Currency'),
                'show' => $this->showIn($title),
            ];
        }

        return $rows;
    }

    /**
     * Why a listing can't be imported: the add form's own rules for the
     * price and description (ArtPieceDetailRules), plus an item number.
     *
     * @return list<string>
     */
    private function problems(string $item, string $title, string $price): array
    {
        $validator = Validator::make(
            ['item number' => $item, 'title' => $title, 'price' => $price],
            [
                'item number' => ['required', 'regex:/^\d{1,20}$/'],
                'title' => ['required', ...self::artPieceDetailRules()['description']],
                'price' => self::artPieceDetailRules()['price'],
            ],
        );

        return array_values($validator->errors()->all());
    }

    private function showIn(string $title): ?string
    {
        foreach (self::SHOWS as $pattern => $show) {
            if (preg_match($pattern, $title) === 1) {
                return $show;
            }
        }

        return null;
    }

    /**
     * @param  array{item: string, title: string, price_cents: int, currency: string, show: ?string}  $row
     */
    private function import(array $row): void
    {
        $series = $row['show'] === null ? null : Series::findOrCreateByName($row['show']);
        $piece = new ArtPiece([
            'description' => $row['title'],
            'price_cents' => $row['price_cents'],
            'currency' => $row['currency'],
            'status' => ArtPieceStatus::Draft,
            'series_id' => $series?->id,
            'name' => ArtPiece::nameFrom($series?->name, []),
        ]);
        $piece->forceFill(['ebay_item_number' => $row['item']])->save();
    }

    /**
     * Pieces added on the site (not imported) whose description starts
     * with an eBay title: probably the same piece, maybe at another price.
     *
     * @param  list<array{item: string, title: string, price_cents: int, currency: string, show: ?string}>  $rows
     */
    private function reportDuplicates(array $rows): void
    {
        $byTitle = collect($rows)->groupBy(fn (array $row): string => Str::lower($row['title']));
        $matches = [];

        foreach (ArtPiece::whereNull('ebay_item_number')->orderBy('id')->get() as $piece) {
            $firstLine = Str::lower(trim(Str::before($piece->description, "\n")));
            $listings = $byTitle->get($firstLine);

            if ($listings !== null) {
                $matches[] = [
                    "#{$piece->id}",
                    '$'.number_format($piece->price_cents / 100, 2),
                    Str::limit($firstLine, 50),
                    $listings->map(fn (array $row): string => $row['item'].' ($'.number_format($row['price_cents'] / 100, 2).')')->implode(', '),
                ];
            }
        }

        if ($matches === []) {
            $this->line('No pieces already on the site match an eBay title.');

            return;
        }

        $this->newLine();
        $this->warn(count($matches).' pieces already on the site have an eBay title as their description (possible duplicates):');
        $this->table(['Piece', 'Store price', 'eBay title', 'eBay item numbers (price)'], $matches);
    }
}
