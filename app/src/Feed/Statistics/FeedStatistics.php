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

    public int $total;

    public \DateTimeImmutable $firstDay;

    /**
     * @param non-empty-array<string, int>                                      $days     the articles of each day
     *                                                                                    that has some, by day
     *                                                                                    "2026-12-07", in order
     * @param list<array{site: string, path: string, count: int, first: string}> $sections the rows of feed_section
     */
    private function __construct(
        private array $days,
        private array $sections,
        private ActivityLevels $levels,
        public \DateTimeImmutable $today,
    ) {
        $this->total = array_sum($days);
        $this->firstDay = self::day(array_key_first($days));
    }

    /**
     * @param array<string, int>                                                $days     the articles of each day
     *                                                                                    that has some, by day
     *                                                                                    "2026-12-07", in order
     * @param list<array{site: string, path: string, count: int, first: string}> $sections the rows of feed_section
     *
     * @return ?self null for a feed without articles
     */
    public static function of(array $days, array $sections, \DateTimeImmutable $now): ?self
    {
        if ([] === $days) {
            return null;
        }

        return new self(
            $days,
            $sections,
            ActivityLevels::of(array_values($days)),
            $now->setTimezone(new \DateTimeZone(self::UTC))->setTime(0, 0),
        );
    }

    public function perDay(): float
    {
        return self::rate($this->total, $this->firstDay, $this->today);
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
        return SectionTree::of($this->sections, $this->total, $this->today);
    }

    private function lastTwelveMonths(): \DateTimeImmutable
    {
        return $this->today->modify('-1 year +1 day');
    }

    private static function day(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day, new \DateTimeZone(self::UTC));
    }
}
