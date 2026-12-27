<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\FindsOrCreatesByName;
use Database\Factories\CharacterFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Someone who appears in pieces, like "Sideshow Bob". A piece can have
 * several. Created by the admin from the add and edit forms; the gallery
 * filter lists the characters in gallery pieces.
 *
 * @property string $name
 * @property string $slug
 */
final class Character extends Model
{
    /** @use HasFactory<CharacterFactory> */
    use FindsOrCreatesByName, HasFactory;

    protected $fillable = ['name', 'slug'];

    /**
     * @return BelongsToMany<ArtPiece, $this>
     */
    public function artPieces(): BelongsToMany
    {
        return $this->belongsToMany(ArtPiece::class);
    }
}
