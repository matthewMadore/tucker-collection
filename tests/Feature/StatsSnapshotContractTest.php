<?php

declare(strict_types=1);

use App\Models\PipelineRun;
use App\Models\StatsSnapshot;

/**
 * The pipeline's example payload: its own test checks the real builder
 * writes exactly this shape, and resources/js/types/stats-contract.ts
 * checks it fits the Stats page's type.
 *
 * @return array<string, int|string|array<array-key, int|float|string|bool|null|array<string, int|float|string|bool|null>>>
 */
function examplePayload(): array
{
    $json = file_get_contents(base_path('analytics/tests/fixtures/stats_snapshot.json'));

    return json_decode($json === false ? '' : $json, true, flags: JSON_THROW_ON_ERROR);
}

test('the Stats page shows a snapshot of the contract\'s shape as is', function () {
    StatsSnapshot::factory()->for(PipelineRun::factory())->create(['payload' => examplePayload()]);

    $this->get(route('stats'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('stats', examplePayload()));
});
