<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What asked for an analytics pipeline run.
 */
enum PipelineRunTrigger: string
{
    /** The hourly schedule (routes/console.php). */
    case Schedule = 'schedule';

    /** An admin's "Update analytics now" button. */
    case Admin = 'admin';

    /** The pipeline's own command line (tucker-analytics request). */
    case Cli = 'cli';
}
