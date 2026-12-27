<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Data\Option;

/**
 * For string enums shown as choices: every case as an Option, its value
 * and its label(), in the order the cases are declared.
 */
trait HasOptions
{
    abstract public function label(): string;

    /**
     * @return list<Option>
     */
    public static function options(): array
    {
        return array_map(fn (self $case): Option => new Option($case->value, $case->label()), self::cases());
    }
}
