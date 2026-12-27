<?php

declare(strict_types=1);

namespace App\Enums;

use App\Concerns\HasOptions;

/**
 * How the visitor orders the gallery (?sort=...), with any filter.
 */
enum GallerySort: string
{
    use HasOptions;

    /** The admin's ranking, then the newest; for Sold, the most recently sold. */
    case Featured = 'featured';

    /** Most views over the Stats period first, from the analytics pipeline. */
    case MostViewed = 'most-viewed';

    public function label(): string
    {
        return match ($this) {
            self::Featured => __('Featured'),
            self::MostViewed => __('Most viewed'),
        };
    }
}
