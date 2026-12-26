<?php

namespace App\Http\Controllers;

use App\Enums\ArtPieceStatus;
use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\Series;
use App\Services\CheckoutService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public, no-login side of the site: published, held and sold pieces.
 */
class GalleryController extends Controller
{
    /**
     * In a shuffled order, 24 at a time; the page loads more as the visitor
     * scrolls. Sold pieces aren't in it: ?show=sold lists only them, most
     * recently sold (last updated) first.
     *
     * The shuffle comes from a seed: each visit gets a new one, and the page
     * sends it back when loading more, so later batches continue the same
     * order (no repeats, nothing skipped).
     */
    public function index(Request $request): Response
    {
        // ?series=the-simpsons shows one series, ?show=sold only sold pieces;
        // anything else (or nothing) shows everything for sale.
        $selected = Series::where('slug', (string) $request->query('series', ''))->first();
        $soldOnly = $request->query('show') === 'sold';
        // Kept below 2^31: JavaScript rounds larger numbers, which would
        // change the seed (and the order) when the page sends it back.
        $seed = $request->integer('seed') ?: random_int(1, 2_147_483_647);

        $artPieces = ($soldOnly ? ArtPiece::where('status', ArtPieceStatus::Sold) : ArtPiece::inGallery())
            ->when($selected !== null, fn ($query) => $query->where('series_id', $selected?->id))
            ->with(['images' => fn ($query) => $query->orderBy('position')])
            ->when(
                $soldOnly,
                fn ($query) => $query->latest('updated_at')->orderByDesc('id'),
                // Shuffle by hashing each piece's id with the seed.
                fn ($query) => $query
                    ->orderByRaw("md5(id || ':' || CAST(? AS text))", [$seed])
                    ->orderBy('id'),
            )
            ->paginate(24)
            ->through(fn (ArtPiece $artPiece) => [
                'id' => $artPiece->id,
                'name' => $artPiece->name,
                'price_cents' => $artPiece->price_cents,
                'status' => $artPiece->status->value,
                'status_label' => $artPiece->status->label(),
                'cover_image_url' => $artPiece->images->first()?->thumbnail_url,
                // Shown as a little stack of cards when there's more than one.
                'image_count' => $artPiece->images->count(),
            ]);

        return Inertia::render('gallery/Index', [
            // A scroll prop: the page loads the next page and appends it as
            // the visitor nears the bottom (endless scroll).
            'artPieces' => Inertia::scroll($artPieces),
            // Only series with something to show, so a new series appears as
            // soon as one of its pieces is published. This and hasSold are
            // closures, so loading more art (a partial reload of
            // artPieces only) doesn't query them again.
            'seriesFilters' => fn () => Series::whereIn('id', ArtPiece::inGallery()->select('series_id'))
                ->orderBy('name')
                ->get()
                ->map(fn (Series $series) => ['value' => $series->slug, 'label' => $series->name])
                ->all(),
            'selectedSeries' => $selected?->slug,
            'soldOnly' => $soldOnly,
            // The Sold filter shows only once something has sold.
            'hasSold' => fn () => ArtPiece::where('status', ArtPieceStatus::Sold)->exists(),
            'seed' => $seed,
        ]);
    }

    public function show(ArtPiece $artPiece): Response
    {
        abort_unless($artPiece->status->isPublic(), 404);

        $artPiece->load(['images' => fn ($query) => $query->orderBy('position')]);

        return Inertia::render('gallery/Show', [
            'artPiece' => [
                'id' => $artPiece->id,
                'name' => $artPiece->name,
                'description' => $artPiece->description,
                'price_cents' => $artPiece->price_cents,
                'status' => $artPiece->status->value,
                'status_label' => $artPiece->status->label(),
                'images' => $artPiece->images->map(fn (ArtPieceImage $image) => $image->toDisplayArray())->all(),
            ],
            'stripeKey' => config('services.stripe.key'),
            'holdMinutes' => CheckoutService::HOLD_MINUTES,
        ]);
    }
}
