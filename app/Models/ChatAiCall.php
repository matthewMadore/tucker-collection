<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ChatAiCallFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One question the chat sent to the AI: the tokens it used and its cost,
 * for the monthly budget.
 *
 * @property int $id
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $cache_write_tokens
 * @property int $cache_read_tokens
 * @property int $cost_microdollars millionths of a dollar
 * @property bool $answered
 * @property CarbonImmutable $created_at
 */
final class ChatAiCall extends Model
{
    /** @use HasFactory<ChatAiCallFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['input_tokens', 'output_tokens', 'cache_write_tokens', 'cache_read_tokens', 'cost_microdollars', 'answered', 'created_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'answered' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * This calendar month's AI spending, in dollars.
     */
    public static function spentThisMonth(): float
    {
        $microdollars = self::query()->where('created_at', '>=', now()->startOfMonth())->sum('cost_microdollars');

        return (float) $microdollars / 1_000_000;
    }
}
