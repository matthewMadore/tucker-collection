<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ArtPieceViewCountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A piece's views over the Stats period, written by the analytics pipeline
 * (the store only reads it). Sorts the gallery by "Most viewed".
 *
 * @property int $art_piece_id
 * @property int $views
 * @property int $visitors
 * @property CarbonImmutable $published_at
 */
final class ArtPieceViewCount extends Model
{
    /** @use HasFactory<ArtPieceViewCountFactory> */
    use HasFactory;

    protected $primaryKey = 'art_piece_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['art_piece_id', 'views', 'visitors', 'published_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ArtPiece, $this>
     */
    public function artPiece(): BelongsTo
    {
        return $this->belongsTo(ArtPiece::class);
    }
}
