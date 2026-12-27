<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PipelineRunRequester;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Scheduled hourly (routes/console.php): asks the analytics pipeline's
 * worker to refresh the Stats page.
 */
#[Signature('app:request-analytics-run')]
#[Description('Ask the analytics pipeline to run (the Stats page refreshes when it finishes)')]
final class RequestAnalyticsRunCommand extends Command
{
    public function handle(PipelineRunRequester $requester): int
    {
        $run = $requester->requestScheduled();

        $this->info($run === null
            ? 'A run is already requested or running.'
            : "Requested analytics run {$run->id}.");

        return self::SUCCESS;
    }
}
