<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where an analytics pipeline run is: requested by the store, then
 * claimed and finished by the pipeline's worker.
 */
enum PipelineRunStatus: string
{
    case Requested = 'requested';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    /**
     * Requested or running: at most one run can be in either at a time.
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::Requested, self::Running];
    }
}
