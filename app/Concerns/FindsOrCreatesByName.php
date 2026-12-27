<?php

declare(strict_types=1);

namespace App\Concerns;

use Illuminate\Support\Str;

/**
 * For models the admin creates by typing a name in a piece form (a series
 * or a character), with `name` and a unique `slug` column.
 */
trait FindsOrCreatesByName
{
    /**
     * The record with this name, created if it's new. Names match by slug,
     * so "the simpsons" and "The Simpsons " are the same (the first spelling
     * saved is kept). Null when the name has nothing a slug can keep
     * (blank, or only symbols like "!!!").
     */
    public static function findOrCreateByName(string $name): ?static
    {
        $name = trim($name);
        $slug = Str::slug($name);

        if ($slug === '') {
            return null;
        }

        return static::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);
    }
}
