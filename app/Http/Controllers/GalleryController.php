<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\GalleryCard;
use App\Data\Option;
use App\Enums\ArtPieceStatus;
use App\Enums\GallerySort;
use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\Character;
use App\Models\Series;
use App\Services\CheckoutService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public, no-login side of the site: published, held and sold pieces.
 */
final class GalleryController extends Controller
{
    /**
     * In the admin's ranking (then unranked pieces, newest first), 24 at a
     * time; the page loads more as the visitor scrolls. Sold pieces aren't
     * in it: ?show=sold lists only them, most recently sold (last updated)
     * first. ?sort=most-viewed puts the most viewed first instead, with any
     * filter; ties (and pieces nobody viewed) keep the usual order.
     */
    public function index(Request $request): Response
    {
        // ?series=the-simpsons shows one series, ?character=sideshow-bob the
        // pieces a character is in, ?show=scenes only scenes, ?show=sold only
        // sold pieces; anything else (or nothing) shows everything for sale.
        $selected = Series::where('slug', (string) $request->query('series', ''))->first();
        $character = Character::where('slug', (string) $request->query('character', ''))->first();
        $soldOnly = $request->query('show') === 'sold';
        $scenesOnly = $request->query('show') === 'scenes';
        $sort = GallerySort::tryFrom((string) $request->query('sort')) ?? GallerySort::Featured;

        $artPieces = ($soldOnly ? ArtPiece::where('status', ArtPieceStatus::Sold) : ArtPiece::inGallery())
            ->when($scenesOnly, fn (Builder $query) => $query->scenes())
            ->when($selected !== null, fn (Builder $query) => $query->where('series_id', $selected?->id))
            ->when($character !== null, fn (Builder $query) => $query->whereRelation('characters', 'characters.id', $character?->id))
            ->with(['images' => fn (Relation $query) => $query->orderBy('position')])
            ->when($sort === GallerySort::MostViewed, fn (Builder $query) => $query->mostViewed())
            ->when(
                $soldOnly,
                fn (Builder $query) => $query->latest('updated_at')->orderByDesc('id'),
                fn (Builder $query) => $query->inGalleryOrder(),
            )
            ->paginate(24)
            ->through(fn (ArtPiece $artPiece): GalleryCard => GalleryCard::fromArtPiece($artPiece));

        // The first two cards' photos: what a visitor sees first (two fit
        // on a phone's screen).
        $preload = [];
        foreach (array_slice($artPieces->items(), 0, 2) as $card) {
            if ($card->coverImageUrl !== null) {
                $preload[] = ['href' => $card->coverImageUrl, 'srcset' => $card->coverSrcset, 'sizes' => GalleryCard::IMAGE_SIZES];
            }
        }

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
                ->map(fn (Series $series): Option => new Option($series->slug, $series->name))
                ->all(),
            'selectedSeries' => $selected?->slug,
            // Characters in gallery pieces, alphabetically, like the series.
            'characterFilters' => fn () => Character::whereIn('id', DB::table('art_piece_character')
                ->whereIn('art_piece_id', ArtPiece::inGallery()->select('id'))
                ->select('character_id'))
                ->orderBy('name')
                ->get()
                ->map(fn (Character $character): Option => new Option($character->slug, $character->name))
                ->all(),
            'selectedCharacter' => $character?->slug,
            'soldOnly' => $soldOnly,
            'scenesOnly' => $scenesOnly,
            // The Sold filter shows only once something has sold, and Scenes
            // once a gallery piece is a scene.
            'hasSold' => fn () => ArtPiece::where('status', ArtPieceStatus::Sold)->exists(),
            'hasScenes' => fn () => ArtPiece::inGallery()->scenes()->exists(),
            'sort' => $sort->value,
            'sortOptions' => GallerySort::options(),
            'cardImageSizes' => GalleryCard::IMAGE_SIZES,
        ])->withViewData('preloadImages', $preload);
    }

    /**
     * A public piece's page, always at its current URL: /art/10 or a
     * renamed piece's old words redirect (301, keeping ?photo=) to
     * /art/10/its-current-name. Drafts 404 before that, so a redirect
     * never reveals a draft's name. ?photo=3 opens on the third photo.
     */
    public function show(Request $request, ArtPiece $artPiece, ?string $slug = null): Response|RedirectResponse
    {
        abort_unless($artPiece->status->isPublic(), 404);

        if (($slug ?? '') !== $artPiece->slug()) {
            $query = $request->getQueryString();

            return redirect()->to($artPiece->publicUrl().($query === null ? '' : '?'.$query), 301);
        }

        $artPiece->load(['images' => fn (Relation $query) => $query->orderBy('position'), 'characters']);
        // The photo the page opens on: what a visitor sees first.
        $mainPhoto = $artPiece->images->get($this->photoIndex($request, $artPiece->images->count()));

        return Inertia::render('gallery/Show', [
            'artPiece' => [
                'id' => $artPiece->id,
                'name' => $artPiece->name,
                'description' => $artPiece->description,
                'price_cents' => $artPiece->price_cents,
                'status' => $artPiece->status->value,
                'status_label' => $artPiece->status->label(),
                'is_scene' => $artPiece->is_scene,
                'images' => $artPiece->images->map(fn (ArtPieceImage $image) => $image->toDisplayArray())->all(),
                // Each links to the gallery filtered to that character.
                'characters' => $artPiece->characters
                    ->map(fn (Character $character): Option => new Option($character->slug, $character->name))
                    ->all(),
            ],
            // Photo numbers start at 1; out of range opens the cover.
            'initialPhotoIndex' => $this->photoIndex($request, $artPiece->images->count()),
            'holdMinutes' => CheckoutService::HOLD_MINUTES,
        ])->withViewData('preloadImages', $mainPhoto === null ? [] : [['href' => $mainPhoto->large_url, 'srcset' => '', 'sizes' => '']]);
    }

    /**
     * Which photo to open first: ?photo=3 is index 2; anything else, 0.
     */
    private function photoIndex(Request $request, int $photos): int
    {
        $photo = $request->integer('photo');

        return $photo >= 1 && $photo <= $photos ? $photo - 1 : 0;
    }
}
