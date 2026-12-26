<?php

namespace App\Concerns;

use Illuminate\Support\Str;

/**
 * For models the admin creates by typing a name in a piece form (a series,
 * like a series), with `name` and a unique `slug` column.
 */
trait FindsOrCreatesByName
{
    /**
     * The record with this name, created if it's new. Names match by slug,
     * so "the simpsons" and "The Simpsons " are the same (the first spelling
     * saved is kept). A blank name means none.
     */
    public static function findOrCreateByName(?string $name): ?static
    {
        $name = trim((string) $name);
        $slug = Str::slug($name);

        if ($slug === '') {
            return null;
        }

        return static::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);
    }
}
