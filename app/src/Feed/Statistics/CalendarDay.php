<?php

declare(strict_types=1);

namespace App\Feed\Statistics;

/**
 * A day of the activity calendar of a feed, up to today.
 */
final readonly class CalendarDay implements CalendarCell
{
    /**
     * @param int  $level         from 0, no article, to 4 (FeedStatistics::level)
     * @param bool $beforeTheFeed whether the day comes before the first article of the feed, which a day without
     *                            articles is not
     */
    public function __construct(
        public \DateTimeImmutable $date,
        public int $count,
        public int $level,
        public bool $beforeTheFeed,
    ) {}

    public function isBeforeTheFirstDay(): bool
    {
        return $this->beforeTheFeed;
    }
}
