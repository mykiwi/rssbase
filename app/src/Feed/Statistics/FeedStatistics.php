<?php

declare(strict_types=1);

namespace App\Feed\Statistics;

/**
 * What a feed publishes, as RssBase read it since its first reading: the same for all the readers of the feed. A day
 * is a day in UTC, by the date that orders the lists.
 */
final readonly class FeedStatistics
{
    private const string UTC = 'UTC';

    /**
     * The first day that the statistics count. A feed may announce the zero date of Hugo, 0001-01-01, or the epoch of
     * Unix, from before the web: its articles keep that date in the lists, and count in the total only.
     */
    private const string FIRST_DAY = '1991-01-01';

    public \DateTimeImmutable $firstDay;

    /**
     * @param non-empty-array<string, int>                                      $days     the articles of each day
     *                                                                                    from FIRST_DAY on, by
     *                                                                                    day "2026-12-07", in order
     * @param list<array{site: string, path: string, count: int, first: string}> $sections the rows of feed_section
     * @param int                                                               $total    all the articles kept
     */
    private function __construct(
        private array $days,
        private array $sections,
        private ActivityLevels $levels,
        public int $total,
        public \DateTimeImmutable $today,
    ) {
        $this->firstDay = self::day(array_key_first($days));
    }

    /**
     * @param array<string, int>                                                $days     the articles of each day
     *                                                                                    that has some, by day
     *                                                                                    "2026-12-07", in order
     * @param list<array{site: string, path: string, count: int, first: string}> $sections the rows of feed_section
     *
     * @return ?self null for a feed without articles from FIRST_DAY on
     */
    public static function of(array $days, array $sections, \DateTimeImmutable $now): ?self
    {
        $dated = array_filter($days, static fn(string $day): bool => $day >= self::FIRST_DAY, \ARRAY_FILTER_USE_KEY);
        if ([] === $dated) {
            return null;
        }

        return new self(
            $dated,
            $sections,
            ActivityLevels::of(array_values($dated)),
            array_sum($days),
            $now->setTimezone(new \DateTimeZone(self::UTC))->setTime(0, 0),
        );
    }

    public function perDay(): float
    {
        return self::rate(array_sum($this->days), $this->firstDay, $this->today);
    }

    /**
     * The articles per day from a first one to today, both days counted.
     */
    public static function rate(int $count, \DateTimeImmutable $since, \DateTimeImmutable $today): float
    {
        $days = (int) $since->setTime(0, 0)->diff($today)->days + 1;

        return $count / max(1, $days);
    }

    /**
     * @return list<int> the years that the calendar can show instead of the last 12 months, the most recent first:
     *                   those that have articles, none while the 12 months hold every article
     */
    public function years(): array
    {
        if ($this->firstDay >= $this->lastTwelveMonths()) {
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
     */
    public function calendar(?int $year, string $locale): ActivityCalendar
    {
        [$from, $to] = null === $year
            ? [$this->lastTwelveMonths(), $this->today]
            : [self::day("{$year}-01-01"), self::day("{$year}-12-31")];

        $calendar = \IntlCalendar::createInstance(self::UTC, $locale);
        $firstWeekday = $calendar?->getFirstDayOfWeek();

        return ActivityCalendar::of(
            $from,
            $to,
            // From 1 for Sunday in ICU to 0 for Sunday in PHP.
            \is_int($firstWeekday) ? $firstWeekday - 1 : 1,
            function (\DateTimeImmutable $day): ?CalendarDay {
                if ($day > $this->today) {
                    return null;
                }

                $count = $this->days[$day->format('Y-m-d')] ?? 0;

                return new CalendarDay($day, $count, $this->levels->level($count), $day < $this->firstDay);
            },
        );
    }

    /**
     * @return list<Section>
     */
    public function sections(): array
    {
        return SectionTree::of($this->sections, $this->total, $this->firstDay, $this->today);
    }

    private function lastTwelveMonths(): \DateTimeImmutable
    {
        // In two steps: on February 29, "-1 year +1 day" would skip March 1.
        return $this->today->modify('+1 day')->modify('-1 year');
    }

    private static function day(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day, new \DateTimeZone(self::UTC));
    }
}
