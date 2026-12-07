<?php

declare(strict_types=1);

namespace App\Feed\Statistics;

/**
 * A day of an activity calendar of a feed.
 */
interface CalendarCell
{
    /**
     * Whether the day comes before the first day of the feed in the calendar: its first article, or its first reading
     * that RssBase kept. Such a day is not a day without articles, or without a reading.
     */
    public function isBeforeTheFirstDay(): bool;
}
