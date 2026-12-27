<?php

declare(strict_types=1);

use App\Models\PipelineRun;
use App\Models\StatsSnapshot;

/**
 * The pipeline's example payload (its own test checks the real builder
 * writes exactly this shape). The store reads the same file, so the two
 * sides can't drift apart unnoticed.
 *
 * @return array<string, int|string|array<array-key, int|float|string|bool|null|array<string, int|float|string|bool|null>>>
 */
function examplePayload(): array
{
    $json = file_get_contents(base_path('analytics/tests/fixtures/stats_snapshot.json'));

    return json_decode($json === false ? '' : $json, true, flags: JSON_THROW_ON_ERROR);
}

/**
 * Every key name in a payload, nested ones included, sorted.
 *
 * @param  array<array-key, int|float|string|bool|null|array<array-key, int|float|string|bool|null|array<array-key, int|float|string|bool|null>>>  $payload
 * @return list<string>
 */
function keyNames(array $payload): array
{
    $names = [];

    foreach ($payload as $key => $value) {
        if (is_string($key)) {
            $names[] = $key;
        }

        if (is_array($value)) {
            $names = [...$names, ...keyNames($value)];
        }
    }

    $names = array_values(array_unique($names));
    sort($names);

    return $names;
}

test('the payload type declared on StatsSnapshot names exactly the contract\'s keys', function () {
    $docComment = (new ReflectionClass(StatsSnapshot::class))->getDocComment();
    preg_match('/@property array\{(.*)\} \$payload/s', $docComment === false ? '' : $docComment, $declared);
    preg_match_all('/(\w+):/', $declared[1] ?? '', $declaredKeys);

    $declaredNames = array_values(array_unique($declaredKeys[1]));
    sort($declaredNames);

    expect($declaredNames)->toBe(keyNames(examplePayload()));
});

test('the Stats page shows a snapshot of the contract\'s shape as is', function () {
    StatsSnapshot::factory()->for(PipelineRun::factory())->create(['payload' => examplePayload()]);

    $this->get(route('stats'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('stats', examplePayload()));
});
