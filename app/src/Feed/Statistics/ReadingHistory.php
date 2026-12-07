<?php

declare(strict_types=1);

namespace App\Feed\Statistics;

use App\Feed\FeedFailure;

/**
 * The readings of a feed by day in UTC, as RssBase kept them from its first one: the same for all the readers of the
 * feed. A day without a row is a day without a reading, except today, which takes its state at its first reading.
 */
final readonly class ReadingHistory
{
    private const string UTC = 'UTC';

    /** The failures of a row, by kind. */
    private const array FAILURES = [
        'unreachable' => FeedFailure::Unreachable,
        'unreadable' => FeedFailure::Unreadable,
        'not_found' => FeedFailure::NotFound,
    ];

    public \DateTimeImmutable $firstDay;

    /**
     * @param non-empty-array<string, list<FeedFailure>> $days     the kinds of the failures of each day with a
     *                                                            reading, by day "2026-12-07", in order
     * @param array<string, int>                         $failures the failed readings of each day with some
     * @param bool                                       $failing  whether the last reading of the feed failed
     * @param \DateTimeImmutable                         $today    in UTC, at midnight
     */
    private function __construct(
        private array $days,
        private array $failures,
        private ?ActivityLevels $levels,
        private bool $failing,
        public \DateTimeImmutable $today,
    ) {
        $this->firstDay = self::day(array_key_first($days));
    }

    /**
     * @param list<array{day: string, readings: int, unreachable: int, unreadable: int, not_found: int}> $rows the rows of
     *                                                                                                          feed_reading_day,
     *                                                                                                          in order
     *
     * @param bool                                                                              $failing whether the last
     *                                                                                                          reading of the feed
     *                                                                                                          failed (feed.failure)
     *
     * @return ?self null for a feed that RssBase never read since it keeps its readings
     */
    public static function of(array $rows, bool $failing, \DateTimeImmutable $now): ?self
    {
        $days = [];
        $failures = [];
        foreach ($rows as $row) {
            $days[$row['day']] = array_values(array_filter(
                self::FAILURES,
                static fn(string $column): bool => $row[$column] > 0,
                \ARRAY_FILTER_USE_KEY,
            ));
            $count = $row['unreachable'] + $row['unreadable'] + $row['not_found'];
            if ($count > 0) {
                $failures[$row['day']] = $count;
            }
        }

        if ([] === $days) {
            return null;
        }

        return new self(
            $days,
            $failures,
            [] === $failures ? null : ActivityLevels::of(array_values($failures)),
            $failing,
            $now->setTimezone(new \DateTimeZone(self::UTC))->setTime(0, 0),
        );
    }

    /**
     * @return list<int> the years with readings, the most recent first: none while the last 12 months hold every one
     */
    public function years(): array
    {
        if ($this->firstDay >= ActivityCalendar::lastTwelveMonths($this->today)) {
            return [];
        }

        $years = array_values(array_unique(array_map(
            static fn(string $day): int => (int) substr($day, offset: 0, length: 4),
            array_keys($this->days),
        )));
        rsort($years);

        return $years;
    }

    /**
     * @param ?int $year null for the last 12 months
     *
     * @return ActivityCalendar<ReadingDay>
     */
    public function calendar(?int $year, string $locale): ActivityCalendar
    {
        return ActivityCalendar::ofYear($year, $this->today, $locale, $this->dayOf(...));
    }

    /**
     * @param ?int $year null for the last 12 months
     *
     * @return list<Outage> the outages with a day in the period, the most recent first
     */
    public function outages(?int $year, int $limit): array
    {
        [$from, $to] = null === $year
            ? [ActivityCalendar::lastTwelveMonths($this->today), $this->today]
            : [self::day("{$year}-01-01"), self::day("{$year}-12-31")];

        $outages = array_filter(
            Outage::all($this->days, $this->today->format('Y-m-d'), $this->failing),
            static fn(Outage $outage): bool => $outage->last >= $from && $outage->first <= $to,
        );

        return array_values(\array_slice(array_reverse($outages), offset: 0, length: $limit));
    }

    public function dayOf(\DateTimeImmutable $day): ?ReadingDay
    {
        $key = $day->format('Y-m-d');
        $failures = $this->days[$key] ?? null;
        $count = $this->failures[$key] ?? 0;

        return match (true) {
            $day > $this->today, $day >= $this->today && null === $failures => null,
            $day < $this->firstDay => new ReadingDay($day, ReadingState::BeforeTheHistory),
            null === $failures => new ReadingDay($day, ReadingState::Unread),
            [] === $failures => new ReadingDay($day, ReadingState::Read),
            default => new ReadingDay(
                $day,
                ReadingState::Failed,
                $failures,
                $count,
                $this->levels?->level($count) ?? 0,
            ),
        };
    }

    private static function day(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day, new \DateTimeZone(self::UTC));
    }
}
