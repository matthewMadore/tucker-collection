<?php

declare(strict_types=1);

use App\Enums\PipelineRunStatus;
use App\Enums\PipelineRunTrigger;
use App\Models\PipelineRun;
use App\Models\StatsSnapshot;
use App\Models\User;

test('anyone can see the stats page, even before the first run', function () {
    $this->get(route('stats'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('gallery/Stats')
            ->where('stats', null)
            ->where('lastUpdatedAt', null)
            ->where('activeRun', null)
            ->where('canRefresh', false)
            ->where('lastFailure', null)
            ->has('nextUpdateAt'));
});

test('the page shows the newest snapshot and when it was published', function () {
    $this->travelTo('2026-12-26 14:20:00');
    StatsSnapshot::factory()->create(['published_at' => now()->subHours(2), 'payload' => ['totals' => ['visitors' => 1]]]);
    $newest = StatsSnapshot::factory()->create(['published_at' => now()->subMinutes(20)]);

    $this->get(route('stats'))->assertInertia(fn ($page) => $page
        ->where('stats', $newest->payload)
        ->where('lastUpdatedAt', $newest->published_at->toIso8601String())
        ->where('nextUpdateAt', now()->setTime(15, 0)->toIso8601String()));
});

test('the page says when a run is requested or running', function () {
    $run = PipelineRun::factory()->running()->create();

    $this->get(route('stats'))->assertInertia(fn ($page) => $page
        ->where('activeRun.status', 'running')
        ->where('activeRun.requested_at', $run->requested_at->toIso8601String()));
});

test('admins can refresh, and see when the last run failed', function () {
    $this->actingAs(User::factory()->create());
    PipelineRun::factory()->create(['finished_at' => now()->subHours(2)]);
    $failed = PipelineRun::factory()->failed()->create(['finished_at' => now()->subHour()]);

    $this->get(route('stats'))->assertInertia(fn ($page) => $page
        ->where('canRefresh', true)
        ->where('lastFailure', ['finished_at' => $failed->finished_at->toIso8601String(), 'failed_check' => 'row_count']));
});

test('visitors are not told about failed runs', function () {
    PipelineRun::factory()->failed()->create();

    $this->get(route('stats'))->assertInertia(fn ($page) => $page->where('lastFailure', null));
});

test('guests cannot ask for a refresh', function () {
    $this->post(route('stats.refresh'))->assertRedirect(route('login'));

    expect(PipelineRun::count())->toBe(0);
});

test('an admin can ask for a refresh, once at a time', function () {
    $admin = User::factory()->create();

    $this->actingAs($admin)->post(route('stats.refresh'))->assertRedirect(route('stats'));
    $this->actingAs($admin)->post(route('stats.refresh'))->assertRedirect(route('stats'));

    $run = PipelineRun::sole();
    expect($run->trigger)->toBe(PipelineRunTrigger::Admin)
        ->and($run->status)->toBe(PipelineRunStatus::Requested)
        ->and($run->requested_by_user_id)->toBe($admin->id);
});

test('refreshing is rate-limited', function () {
    $this->actingAs(User::factory()->create());

    foreach (range(1, 5) as $attempt) {
        $this->post(route('stats.refresh'))->assertRedirect();
    }

    $this->post(route('stats.refresh'))->assertTooManyRequests();
});
