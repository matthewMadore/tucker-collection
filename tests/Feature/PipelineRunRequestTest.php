<?php

use App\Enums\PipelineRunStatus;
use App\Enums\PipelineRunTrigger;
use App\Models\PipelineRun;
use App\Models\User;
use App\Services\PipelineRunRequester;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

test('the hourly command requests a run', function () {
    $this->artisan('app:request-analytics-run')->expectsOutputToContain('Requested analytics run')->assertSuccessful();

    $run = PipelineRun::sole();
    expect($run->trigger)->toBe(PipelineRunTrigger::Schedule)
        ->and($run->status)->toBe(PipelineRunStatus::Requested)
        ->and($run->requested_at)->not->toBeNull();
});

test('the command is scheduled every hour', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('app:request-analytics-run');

    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command, 'app:request-analytics-run'));
    expect($event->expression)->toBe('0 * * * *');
});

test('no second run is requested while one is requested or running', function (string $state) {
    PipelineRun::factory()->{$state}()->create();

    $this->artisan('app:request-analytics-run')->expectsOutputToContain('already requested or running');

    expect(PipelineRun::count())->toBe(1);
})->with(['requested', 'running']);

test('a finished or failed run does not block a new request', function () {
    PipelineRun::factory()->create();
    PipelineRun::factory()->failed()->create();

    expect(app(PipelineRunRequester::class)->request(PipelineRunTrigger::Schedule))->not->toBeNull();
});

test('the database itself allows only one active run', function () {
    PipelineRun::factory()->requested()->create();

    expect(fn () => DB::table('pipeline_runs')->insert([
        'trigger' => 'admin', 'status' => 'running', 'requested_at' => now(),
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('a request records which admin asked', function () {
    $admin = User::factory()->create();

    $run = app(PipelineRunRequester::class)->request(PipelineRunTrigger::Admin, $admin);

    expect($run->requested_by_user_id)->toBe($admin->id)
        ->and($run->trigger)->toBe(PipelineRunTrigger::Admin);
});
