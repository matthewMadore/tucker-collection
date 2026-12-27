<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\FaqEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One question and its approved answer in the chat's answer bank
 * (FaqMatcher matches visitors' questions to these).
 *
 * @property int $id
 * @property string $question
 * @property string $answer
 * @property string $keywords other words people use for the same question
 * @property bool $is_published
 * @property ?CarbonImmutable $created_at
 * @property ?CarbonImmutable $updated_at
 */
final class FaqEntry extends Model
{
    /** @use HasFactory<FaqEntryFactory> */
    use HasFactory;

    protected $fillable = ['question', 'answer', 'keywords', 'is_published'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
        ];
    }

    /**
     * Approved entries: the only ones matched or shown.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('is_published', true);
    }
}
