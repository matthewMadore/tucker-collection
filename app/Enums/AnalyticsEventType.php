<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a visitor did, as recorded in the events table for the analytics
 * pipeline (analytics/docs/events.md).
 */
enum AnalyticsEventType: string
{
    case PageView = 'page_view';
    case PhotoView = 'photo_view';
    case FilterUsed = 'filter_used';
    case AskClicked = 'ask_clicked';
    case ContactSent = 'contact_sent';

    /**
     * The types browsers may send to the collector. contact_sent is
     * recorded by the server when a message is saved, never by a browser.
     *
     * @return list<self>
     */
    public static function fromBrowser(): array
    {
        return [self::PageView, self::PhotoView, self::FilterUsed, self::AskClicked];
    }
}
