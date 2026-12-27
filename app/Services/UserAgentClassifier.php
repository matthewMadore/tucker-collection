<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Turns a browser's user agent into what analytics needs, so the user
 * agent itself never has to be stored: the kind of device, and whether
 * it's a known crawler.
 */
final class UserAgentClassifier
{
    /**
     * Crawlers, link previewers and headless browsers. Matched
     * case-insensitively anywhere in the user agent.
     */
    private const string BOT_PATTERN = '/bot|crawl|spider|slurp|preview|headless|lighthouse|facebookexternalhit|embedly|curl|wget|python-requests|httpclient/i';

    /**
     * An empty user agent (none sent) counts as a bot: real browsers send one.
     */
    public function isBot(string $userAgent): bool
    {
        return $userAgent === '' || preg_match(self::BOT_PATTERN, $userAgent) === 1;
    }

    /**
     * mobile, tablet or desktop. iPads that ask for desktop sites look like
     * Macs and count as desktop.
     */
    public function deviceClass(string $userAgent): string
    {
        if (preg_match('/ipad|tablet|kindle|silk|(android(?!.*mobile))/i', $userAgent) === 1) {
            return 'tablet';
        }

        if (preg_match('/mobi|iphone|ipod|android|blackberry|opera mini/i', $userAgent) === 1) {
            return 'mobile';
        }

        return 'desktop';
    }
}
