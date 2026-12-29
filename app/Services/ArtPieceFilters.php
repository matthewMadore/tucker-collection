<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\Option;
use App\Enums\ArtPieceStatus;
use App\Enums\GallerySort;
use App\Models\ArtPiece;
use App\Models\Character;
use App\Models\Series;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The Filter and Sort menus, shared by the public gallery and the admin
 * dashboard. ?series=the-simpsons shows one series, ?character=sideshow-bob
 * the pieces a character is in, ?show=scenes only scenes (?show=sold and,
 * for the admin, ?show=drafts are handled by the page, since they pick the
 * statuses); ?sort=most-viewed puts the most viewed first.
 */
final readonly class ArtPieceFilters
{
    private function __construct(
        public ?Series $series,
        public ?Character $character,
        /** The ?show= choice, if the page offers it; else null. */
        public ?string $show,
        public GallerySort $sort,
    ) {}

    /**
     * @param  list<string>  $shows  the ?show= choices the page offers
     */
    public static function fromRequest(Request $request, array $shows): self
    {
        $show = (string) $request->query('show', '');

        return new self(
            Series::where('slug', (string) $request->query('series', ''))->first(),
            Character::where('slug', (string) $request->query('character', ''))->first(),
            in_array($show, $shows, true) ? $show : null,
            GallerySort::tryFrom((string) $request->query('sort')) ?? GallerySort::Featured,
        );
    }

    /**
     * Narrow the pieces to the chosen series, character or scenes, and put
     * them in order: the most viewed first if chosen, then the admin's
     * ranking (sold pieces: the most recently sold first). Ties keep the
     * usual order.
     *
     * @param  Builder<ArtPiece>  $query
     * @return Builder<ArtPiece>
     */
    public function apply(Builder $query): Builder
    {
        return $query
            ->when($this->show === 'scenes', fn (Builder $query) => $query->scenes())
            ->when($this->series !== null, fn (Builder $query) => $query->where('series_id', $this->series?->id))
            ->when($this->character !== null, fn (Builder $query) => $query->whereRelation('characters', 'characters.id', $this->character?->id))
            ->when($this->sort === GallerySort::MostViewed, fn (Builder $query) => $query->mostViewed())
            ->when(
                $this->show === 'sold',
                fn (Builder $query) => $query->latest('updated_at')->orderByDesc('id'),
                fn (Builder $query) => $query->inGalleryOrder(),
            );
    }

    /**
     * The menus' props. The choices are closures, so loading more cards (a
     * partial reload of the cards only) doesn't query them again.
     *
     * @param  Closure(): Builder<ArtPiece>  $pool  the pieces the menu offers series, characters and scenes from
     * @return array{seriesFilters: Closure(): array<int, Option>, selectedSeries: ?string, characterFilters: Closure(): array<int, Option>, selectedCharacter: ?string, soldOnly: bool, scenesOnly: bool, hasSold: Closure(): bool, hasScenes: Closure(): bool, sort: string, sortOptions: list<Option>}
     */
    public function props(Closure $pool): array
    {
        return [
            // Only series with something to show, alphabetically.
            'seriesFilters' => fn (): array => Series::whereIn('id', $pool()->select('series_id'))
                ->orderBy('name')
                ->get()
                ->map(fn (Series $series): Option => new Option($series->slug, $series->name))
                ->values()
                ->all(),
            'selectedSeries' => $this->series?->slug,
            'characterFilters' => fn (): array => Character::whereIn('id', DB::table('art_piece_character')
                ->whereIn('art_piece_id', $pool()->select('id'))
                ->select('character_id'))
                ->orderBy('name')
                ->get()
                ->map(fn (Character $character): Option => new Option($character->slug, $character->name))
                ->values()
                ->all(),
            'selectedCharacter' => $this->character?->slug,
            'soldOnly' => $this->show === 'sold',
            'scenesOnly' => $this->show === 'scenes',
            // Sold shows once something has sold; Scenes once a piece is a scene.
            'hasSold' => fn (): bool => ArtPiece::where('status', ArtPieceStatus::Sold)->exists(),
            'hasScenes' => fn (): bool => $pool()->scenes()->exists(),
            'sort' => $this->sort->value,
            'sortOptions' => GallerySort::options(),
        ];
    }
}
