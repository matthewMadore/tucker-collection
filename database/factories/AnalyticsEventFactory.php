<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AnalyticsEventType;
use App\Models\AnalyticsEvent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AnalyticsEvent>
 */
final class AnalyticsEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<model-property<AnalyticsEvent>, mixed>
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
