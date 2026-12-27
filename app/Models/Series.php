<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\FindsOrCreatesByName;
use Database\Factories\SeriesFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A show pieces come from, like "The Simpsons". Created by the admin from
 * the add and edit forms; the gallery filter lists the series that have
 * public pieces.
 *
 * @property string $name
 * @property string $slug
 */
final class Series extends Model
{
    /** @use HasFactory<SeriesFactory> */
    use FindsOrCreatesByName, HasFactory;

    protected $table = 'series';

    protected $fillable = ['name', 'slug'];

    /**
     * @return HasMany<ArtPiece, $this>
     */
    public function artPieces(): HasMany
    {
        return $this->hasMany(ArtPiece::class);
    }
}
