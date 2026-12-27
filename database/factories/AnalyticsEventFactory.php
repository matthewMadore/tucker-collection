<?php

namespace Database\Factories;

use App\Enums\AnalyticsEventType;
use App\Models\AnalyticsEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AnalyticsEvent>
 */
class AnalyticsEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array{event_uuid: string, event_type: AnalyticsEventType, occurred_at: CarbonImmutable, visitor_id: string, path: string, device_class: string, is_bot: bool}
     */
    public function definition(): array
    {
        return [
            'event_uuid' => (string) Str::uuid(),
            'event_type' => AnalyticsEventType::PageView,
            'occurred_at' => now(),
            'visitor_id' => (string) Str::uuid(),
            'path' => '/',
            'device_class' => 'desktop',
            'is_bot' => false,
        ];
    }
}
