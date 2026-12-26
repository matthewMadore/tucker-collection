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
     * scrolls. A scene's pieces stay together, in scene order, wherever the
     * scene lands. Sold pieces aren't in it: ?show=sold lists only them,
     * most recently sold (last updated) first.
     *
     * The shuffle comes from a seed: each visit gets a new one, and the page
     * sends it back when loading more, so later batches continue the same
     * order (no repeats, nothing skipped).
     */
    public function index(Request $request): Response
    {
        // ?series=the-simpsons shows one series, ?show=storyboards only pieces
        // in a scene, ?show=sold only sold pieces; anything else (or nothing)
        // shows everything for sale.
        $selected = Series::where('slug', (string) $request->query('series', ''))->first();
        $storyboardsOnly = $request->query('show') === 'storyboards';
        $soldOnly = $request->query('show') === 'sold';
        // Kept below 2^31: JavaScript rounds larger numbers, which would
        // change the seed (and the order) when the page sends it back.
        $seed = $request->integer('seed') ?: random_int(1, 2_147_483_647);

        $artPieces = ($soldOnly ? ArtPiece::where('status', ArtPieceStatus::Sold) : ArtPiece::inGallery())
            ->when($selected !== null, fn ($query) => $query->where('series_id', $selected?->id))
            ->when($storyboardsOnly, fn ($query) => $query->whereNotNull('scene_id'))
            ->with(['scene', 'images' => fn ($query) => $query->orderBy('position')])
            ->when(
                $soldOnly,
                fn ($query) => $query->latest('updated_at')->orderByDesc('id'),
                // Shuffle by hashing each piece's id, or its scene's, with the
                // seed: a scene's pieces share a hash, so they stay together.
                fn ($query) => $query
                    ->orderByRaw("md5(coalesce('scene-' || scene_id, 'piece-' || id) || ':' || CAST(? AS text))", [$seed])
                    ->orderBy('scene_position')
                    ->orderBy('id'),
            )
            ->paginate(24)
            ->through(fn (ArtPiece $artPiece) => [
                'id' => $artPiece->id,
                'name' => $artPiece->name,
                // Read by screen readers ("from the Opening storyboard").
                'scene_name' => $artPiece->scene?->name,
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
            // soon as one of its pieces is published. This, hasStoryboards and
            // hasSold are closures, so loading more art (a partial reload of
            // artPieces only) doesn't query them again.
            'seriesFilters' => fn () => Series::whereIn('id', ArtPiece::inGallery()->select('series_id'))
                ->orderBy('name')
                ->get()
                ->map(fn (Series $series) => ['value' => $series->slug, 'label' => $series->name])
                ->all(),
            'selectedSeries' => $selected?->slug,
            'storyboardsOnly' => $storyboardsOnly,
            'soldOnly' => $soldOnly,
            // The Storyboards and Sold filters show only once there's
            // something to show.
            'hasStoryboards' => fn () => ArtPiece::inGallery()->whereNotNull('scene_id')->exists(),
            'hasSold' => fn () => ArtPiece::where('status', ArtPieceStatus::Sold)->exists(),
            'seed' => $seed,
        ]);
    }

    public function show(ArtPiece $artPiece): Response
    {
        abort_unless($artPiece->status->isPublic(), 404);

        $artPiece->load(['images' => fn ($query) => $query->orderBy('position')]);

        return Inertia::render('gallery/Show', [
            // The rest of its storyboard, if it's part of one: the scene's
            // public pieces in order, this one included and marked.
            'scene' => $artPiece->scene === null ? null : [
                'name' => $artPiece->scene->name,
                'pieces' => $artPiece->scene->artPieces()
                    ->visibleToPublic()
                    ->with(['images' => fn ($query) => $query->orderBy('position')])
                    ->orderBy('scene_position')
                    ->orderBy('id')
                    ->get()
                    ->map(fn (ArtPiece $scenePiece) => [
                        'id' => $scenePiece->id,
                        'name' => $scenePiece->name,
                        'cover_image_url' => $scenePiece->images->first()?->large_url,
                        'cover_thumbnail_url' => $scenePiece->images->first()?->thumbnail_url,
                        'is_current' => $scenePiece->is($artPiece),
                    ])
                    ->all(),
            ],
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
