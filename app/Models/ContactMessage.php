<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ContactTopic;
use Carbon\CarbonImmutable;
use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message sent through the public contact form: a question about a piece,
 * an offer to buy, or anything else. Admins read them on the Messages page;
 * read_at is set once they've seen it.
 *
 * @property string $name
 * @property string $email
 * @property ContactTopic $topic
 * @property string $message
 * @property ?CarbonImmutable $read_at
 */
final class ContactMessage extends Model
{
    /** @use HasFactory<ContactMessageFactory> */
    use HasFactory;

    protected $fillable = ['name', 'email', 'topic', 'art_piece_id', 'message', 'read_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'topic' => ContactTopic::class,
            'read_at' => 'datetime',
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
