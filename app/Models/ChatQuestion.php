<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ChatAnswerSource;
use Carbon\CarbonImmutable;
use Database\Factories\ChatQuestionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A question a visitor asked the chat, and what they got.
 *
 * @property int $id
 * @property string $question with emails and long numbers masked
 * @property ?string $answer
 * @property ChatAnswerSource $source
 * @property ?int $faq_entry_id
 * @property ?int $art_piece_id
 * @property CarbonImmutable $created_at
 */
final class ChatQuestion extends Model
{
    /** @use HasFactory<ChatQuestionFactory> */
    use HasFactory;

    use MassPrunable;

    /** How long questions are kept. */
    public const int KEEP_DAYS = 90;

    public $timestamps = false;

    protected $fillable = ['question', 'answer', 'source', 'faq_entry_id', 'art_piece_id', 'created_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => ChatAnswerSource::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ArtPiece, $this>
     */
    public function artPiece(): BelongsTo
    {
        return $this->belongsTo(ArtPiece::class);
    }

    /**
     * Questions older than KEEP_DAYS (deleted nightly by model:prune).
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
