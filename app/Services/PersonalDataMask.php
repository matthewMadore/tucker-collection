<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Hides personal details people type into the chat before it's saved:
 * email addresses become [email], and runs of seven or more digits
 * (phone and card numbers, with or without spaces and dashes) become
 * [number]. Prices and years are shorter, so they're kept.
 */
final readonly class PersonalDataMask
{
    public function mask(string $text): string
    {
        $text = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $text) ?? $text;

        return preg_replace('/\+?\d(?:[\s().-]*\d){6,}/', '[number]', $text) ?? $text;
    }
}
