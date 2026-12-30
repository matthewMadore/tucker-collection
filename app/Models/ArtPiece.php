<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\TransitionsStatus;
use App\Enums\ArtPieceStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ArtPieceFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property ArtPieceStatus $status
 * @property ?int $series_id
 * @property ?int $gallery_position
 * @property ?int $unranked_position
 * @property bool $is_scene
 * @property ?CarbonImmutable $held_until
 */
final class ArtPiece extends Model
{
    /** The name of a piece with no show or characters yet. */
    public const string UNTITLED = 'Untitled piece';

    /**
     * The most a description can be: what a gallery card shows (about three
     * lines on a phone). The rest goes in extended_description, shown only
     * on the piece's own page.
     */
    public const int DESCRIPTION_MAX = 150;

    /** @use HasFactory<ArtPieceFactory> */
    use HasFactory, TransitionsStatus;

    private const int SLUG_LENGTH = 80;

    /**
     * The columns' defaults, so a piece made without them (not through the
     * forms) has text, not null, before it's reloaded.
     */
    protected $attributes = ['description' => '', 'extended_description' => ''];

    protected $fillable = ['name', 'description', 'extended_description', 'series_id', 'is_scene', 'price_cents', 'currency', 'status', 'held_until'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ArtPieceStatus::class,
            'is_scene' => 'boolean',
            'held_until' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ArtPieceImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ArtPieceImage::class);
    }

    /**
     * @return BelongsTo<Series, $this>
     */
    public function series(): BelongsTo
    {
        return $this->belongsTo(Series::class);
    }

    /**
     * Who appears in the piece, alphabetically.
     *
     * @return BelongsToMany<Character, $this>
     */
    public function characters(): BelongsToMany
    {
        return $this->belongsToMany(Character::class)->orderBy('name');
    }

    /**
     * What a piece's name is built from, since it isn't typed: the show and
     * the short description ("The Simpsons: Homer reading on the couch"),
     * either one alone, or "Untitled piece". Not the characters: they're the
     * admin's tags for the filters, hidden from visitors, and the name is the
     * page's title and address. At most 255 characters (the column's limit).
     */
    public static function nameFrom(?string $seriesName, string $description): string
    {
        $series = trim($seriesName ?? '');
        // One line, without a closing full stop: it's a title.
        $about = rtrim(Str::squish($description), '.');

        $name = match (true) {
            $series !== '' && $about !== '' => $series.': '.$about,
            $series !== '' => $series,
            $about !== '' => $about,
            default => self::UNTITLED,
        };

        return Str::limit($name, 254, '…');
    }

    /**
     * Set the piece's characters from the names typed in a form: existing
     * ones are reused (matched by slug), new ones created, blanks and
     * repeats ignored, and characters no longer listed are unlinked.
     *
     * @param  list<string>  $names
     */
    public function syncCharacterNames(array $names): void
    {
        $ids = collect($names)
            ->map(fn (string $name) => Character::findOrCreateByName($name)?->id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $this->characters()->sync($ids);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * A checkout, payment or shipment is in progress for this piece. Its
     * status then belongs to checkout, hold expiry, shipping and refunds,
     * not to the status buttons. (Cancelled and refunded orders void their
     * item, so they don't count.)
     */
    public function hasOpenOrder(): bool
    {
        return $this->orderItems()->whereNull('voided_at')->exists();
    }

    /**
     * Pieces visitors can see in the public gallery (everything but drafts).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleToPublic(Builder $query): void
    {
        $query->whereIn('status', ArtPieceStatus::publicCases());
    }

    /**
     * Scene pieces (a set of drawings from one scene, as one listing).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function scenes(Builder $query): void
    {
        $query->where('is_scene', true);
    }

    /**
     * Pieces in the main gallery: for sale, or held while someone checks
     * out. Sold pieces have their own Sold filter instead.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inGallery(Builder $query): void
    {
        $query->whereIn('status', [ArtPieceStatus::Published->value, ArtPieceStatus::Held->value]);
    }

    /**
     * The name as it reads in the piece's public URL: lowercase words joined
     * by hyphens ("extended-scene-sideshow-bob-the-simpsons"), cut at a
     * whole word after 80 characters. A scene starts with "scene-" unless
     * its name already says scene. Empty for a name with no letters or
     * digits.
     */
    public function slug(): string
    {
        $slug = Str::slug($this->name);

        if ($this->is_scene && ! in_array('scene', explode('-', $slug), true)) {
            $slug = $slug === '' ? 'scene' : "scene-{$slug}";
        }

        if (strlen($slug) <= self::SLUG_LENGTH) {
            return $slug;
        }

        $cut = substr($slug, 0, self::SLUG_LENGTH + 1);

        return str_contains($cut, '-') ? Str::beforeLast($cut, '-') : substr($slug, 0, self::SLUG_LENGTH);
    }

    /**
     * The piece's public page: /art/10/extended-scene-sideshow-bob. The
     * number finds the piece; the words are for people and search engines,
     * and a renamed piece's old words redirect here.
     */
    public function publicUrl(): string
    {
        $slug = $this->slug();

        return route('gallery.show', $slug === '' ? ['artPiece' => $this] : ['artPiece' => $this, 'slug' => $slug], absolute: false);
    }

    /**
     * Ranked pieces first (1, 2, 3...), then the unranked ones in the order
     * set by dragging (unranked_position; new pieces go to the front).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inGalleryOrder(Builder $query): void
    {
        $query->orderByRaw('art_pieces.gallery_position asc nulls last')
            ->orderByRaw('art_pieces.unranked_position asc nulls first')
            ->orderByDesc('art_pieces.id');
    }

    /**
     * Most views first (pieces without a count have none). Ties keep the
     * order added after this, so put inGalleryOrder() last.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function mostViewed(Builder $query): void
    {
        $query->orderByRaw('coalesce((select views from art_piece_view_counts where art_piece_view_counts.art_piece_id = art_pieces.id), 0) desc');
    }

    /**
     * Put this piece at a place in the gallery ranking.
     *
     * Pieces from that place on move down one, and the place it left is
     * closed up, so ranks stay 1, 2, 3... with no gaps. A position past the
     * end puts it last among the ranked pieces. Shifting doesn't touch
     * updated_at: a rank isn't an edit (and Sold lists by last update).
     */
    public function moveToGalleryPosition(int $position): void
    {
        DB::transaction(function () use (&$position): void {
            self::lockGalleryRanking();
            $this->leaveGalleryRanking();

            $position = min($position, self::whereNotNull('gallery_position')->whereKeyNot($this->id)->count() + 1);
            self::where('gallery_position', '>=', $position)->whereKeyNot($this->id)->toBase()->increment('gallery_position');
            self::whereKey($this->id)->toBase()->update(['gallery_position' => $position]);
        });

        $this->gallery_position = $position;
        $this->syncOriginalAttribute('gallery_position');
    }

    /**
     * Unrank this piece, closing up the place it left. It goes to the front
     * of the unranked pieces, right behind the ranked ones.
     */
    public function removeFromGalleryRanking(): void
    {
        $front = 0;

        DB::transaction(function () use (&$front): void {
            self::lockGalleryRanking();
            $this->leaveGalleryRanking();
            $front = self::frontOfUnranked();
            self::whereKey($this->id)->toBase()->update(['gallery_position' => null, 'unranked_position' => $front]);
        });

        $this->gallery_position = null;
        $this->unranked_position = $front;
        $this->syncOriginal();
    }

    /**
     * Put this unranked piece at a place among the unranked pieces (1 is the
     * front, right behind the ranked ones; past the end puts it last). The
     * group is renumbered 1, 2, 3... in its new order.
     */
    public function moveToUnrankedPosition(int $position): void
    {
        DB::transaction(function () use ($position): void {
            self::lockGalleryRanking();

            $ids = self::whereNull('gallery_position')
                ->whereKeyNot($this->id)
                ->orderByRaw('unranked_position asc nulls first')
                ->orderByDesc('id')
                ->pluck('id')
                ->all();
            array_splice($ids, max(0, min($position, count($ids) + 1) - 1), 0, [$this->id]);

            $places = [];
            $bindings = [];
            foreach (array_values($ids) as $index => $id) {
                $places[] = '(?::bigint, ?::integer)';
                array_push($bindings, $id, $index + 1);
            }

            DB::update(
                'update art_pieces set unranked_position = places.place
                 from (values '.implode(', ', $places).') as places (id, place)
                 where art_pieces.id = places.id',
                $bindings,
            );
        });

        $place = self::whereKey($this->id)->value('unranked_position');
        $this->unranked_position = is_numeric($place) ? (int) $place : null;
        $this->syncOriginalAttribute('unranked_position');
    }

    /**
     * One less than the lowest unranked place: the front of the unranked
     * pieces (numbers may go below 1; only their order matters).
     */
    private static function frontOfUnranked(): int
    {
        $lowest = self::whereNull('gallery_position')->min('unranked_position');

        return (is_numeric($lowest) ? (int) $lowest : 1) - 1;
    }

    protected static function booted(): void
    {
        // A new piece goes to the front of the unranked ones.
        self::creating(function (ArtPiece $artPiece): void {
            if ($artPiece->gallery_position === null && $artPiece->unranked_position === null) {
                $artPiece->unranked_position = self::frontOfUnranked();
            }
        });

        // A deleted piece's place closes up, like unranking it.
        self::deleted(function (ArtPiece $artPiece): void {
            $position = $artPiece->gallery_position;

            if ($position !== null) {
                DB::transaction(function () use ($position): void {
                    self::lockGalleryRanking();
                    self::closeGalleryGap($position);
                });
            }
        });
    }

    /**
     * Close up the place this piece holds now (read under the lock, so
     * it's current), if it's ranked.
     */
    private function leaveGalleryRanking(): void
    {
        $current = self::whereKey($this->id)->value('gallery_position');

        if (is_numeric($current)) {
            self::closeGalleryGap((int) $current);
        }
    }

    /**
     * Move every piece ranked after $position up one.
     */
    private static function closeGalleryGap(int $position): void
    {
        self::where('gallery_position', '>', $position)->toBase()->decrement('gallery_position');
    }

    /**
     * One ranking change at a time, until the transaction ends (two admins
     * moving pieces at once would otherwise shift from stale numbers).
     */
    private static function lockGalleryRanking(): void
    {
        DB::select('select pg_advisory_xact_lock(?)', [crc32('art_pieces.gallery_position')]);
    }
}
