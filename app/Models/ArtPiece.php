<?php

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
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property ArtPieceStatus $status
 * @property ?int $series_id
 * @property ?int $scene_id
 * @property ?int $scene_position
 * @property ?CarbonImmutable $held_until
 */
class ArtPiece extends Model
{
    /** @use HasFactory<ArtPieceFactory> */
    use HasFactory, TransitionsStatus;

    protected $fillable = ['name', 'description', 'series_id', 'scene_id', 'scene_position', 'price_cents', 'currency', 'status', 'held_until'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ArtPieceStatus::class,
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
     * @return BelongsTo<Scene, $this>
     */
    public function scene(): BelongsTo
    {
        return $this->belongsTo(Scene::class);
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
}
