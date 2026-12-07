<?php

declare(strict_types=1);

namespace App\Feed\Statistics;

use App\Feed\FeedFailure;

/**
 * A day of the history of the readings of a feed, up to today.
 */
final readonly class ReadingDay implements CalendarCell
{
    /**
     * @param list<FeedFailure> $failures the kinds of the failures of the day, in the order of FeedFailure
     * @param int               $count    the failed readings of the day
     * @param int               $level    from 0, no failure, to 4, as the failed days of the feed set it
     *                                    (ActivityLevels)
     */
    public function __construct(
        public \DateTimeImmutable $date,
        public ReadingState $state,
        public array $failures = [],
        public int $count = 0,
        public int $level = 0,
    ) {}

    public function isBeforeTheFirstDay(): bool
    {
        return ReadingState::BeforeTheHistory === $this->state;
    }
}
