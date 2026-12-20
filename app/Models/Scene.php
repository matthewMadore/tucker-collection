<?php

namespace App\Models;

use App\Concerns\FindsOrCreatesByName;
use Database\Factories\SceneFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pieces that belong together, like the storyboard drawings of one cartoon
 * scene. The gallery keeps a scene's pieces side by side, in order.
 *
 * @property string $name
 * @property string $slug
 */
class Scene extends Model
{
    /** @use HasFactory<SceneFactory> */
    use FindsOrCreatesByName, HasFactory;

    protected $fillable = ['name', 'slug'];

    /**
     * @return HasMany<ArtPiece, $this>
     */
    public function artPieces(): HasMany
    {
        return $this->hasMany(ArtPiece::class);
    }

    /**
     * The position after the scene's last piece, for a piece added without
     * one.
     */
    public function nextPosition(): int
    {
        return (int) $this->artPieces()->max('scene_position') + 1;
    }
}
