<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\GalleryCard;
use App\Data\PublicArtPiece;
use App\Enums\ArtPieceStatus;
use App\Models\ArtPiece;
use App\Services\ArtPieceFilters;
use App\Services\CheckoutService;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $filters = ArtPieceFilters::fromRequest($request, ['scenes', 'sold']);

        $artPieces = $filters->apply($filters->show === 'sold' ? ArtPiece::where('status', ArtPieceStatus::Sold) : ArtPiece::inGallery())
            ->with(['images' => fn (Relation $query) => $query->orderBy('position'), 'series', 'characters'])
            ->paginate(24)
            ->through(fn (ArtPiece $artPiece): GalleryCard => GalleryCard::fromArtPiece($artPiece));

        /*
         * The first two cards' photos: what a visitor sees first (two fit
         * on a phone's screen).
         */
        $preload = [];
        foreach (array_slice($artPieces->items(), 0, 2) as $card) {
            if ($card->coverImageUrl !== null) {
                $preload[] = ['href' => $card->coverImageUrl, 'srcset' => $card->coverSrcset, 'sizes' => GalleryCard::IMAGE_SIZES];
            }
        }

        return Inertia::render('gallery/Index', [
            /*
             * A scroll prop: the page loads the next page and appends it as
             * the visitor nears the bottom (endless scroll).
             */
            'artPieces' => Inertia::scroll($artPieces),
            // The menus offer what's in the gallery (for sale or held).
            ...$filters->props(fn () => ArtPiece::inGallery()),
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

        $artPiece->load(['images' => fn (Relation $query) => $query->orderBy('position'), 'series', 'characters']);
        /*
         * The photo the page opens on (?photo=3 is the third): what a visitor
         * sees first.
         */
        $photoIndex = $this->photoIndex($request, $artPiece->images->count());
        $mainPhoto = $artPiece->images->get($photoIndex);

        return Inertia::render('gallery/Show', [
            'artPiece' => PublicArtPiece::fromArtPiece($artPiece),
            'initialPhotoIndex' => $photoIndex,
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
