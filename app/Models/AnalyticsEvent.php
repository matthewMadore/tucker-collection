<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AnalyticsEventType;
use Carbon\CarbonImmutable;
use Database\Factories\AnalyticsEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One anonymous view or click, for the analytics pipeline. Append-only:
 * rows are written by AnalyticsEventRecorder and never updated.
 *
 * @property AnalyticsEventType $event_type
 * @property CarbonImmutable $occurred_at
 * @property string $visitor_id
 * @property ?int $art_piece_id
 * @property ?string $referrer_host
 * @property string $device_class
 * @property bool $is_bot
 */
final class AnalyticsEvent extends Model
{
    /** @use HasFactory<AnalyticsEventFactory> */
    use HasFactory;

    protected $table = 'events';

    public $timestamps = false;

    protected $fillable = [
        'event_uuid', 'schema_version', 'event_type', 'occurred_at', 'visitor_id', 'path',
        'art_piece_id', 'image_id', 'image_position', 'filter', 'referrer_host', 'device_class', 'is_bot',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_type' => AnalyticsEventType::class,
            'occurred_at' => 'datetime',
            'is_bot' => 'boolean',
        ];
    }
}
