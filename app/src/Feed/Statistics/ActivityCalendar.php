<?php

declare(strict_types=1);

namespace App\Feed\Statistics;

/**
 * The days of a period of a feed, as GitHub shows the contributions of an account: a column for each week, from the
 * first day of the week in the language of the site, and the name of each month above the column where it starts. Its
 * days are those of the articles of the feed (CalendarDay) or of its readings (ReadingDay).
 *
 * @template TDay of CalendarCell
 */
final readonly class ActivityCalendar
{
    private const string UTC = 'UTC';

    /**
     * Columns between the name of the first month and the next one: less would write one on the other.
     */
    private const int MONTH_WIDTH = 3;

    /**
     * @param list<list<?TDay>>              $weeks    7 days each, null out of the period and after today
     * @param array<int, \DateTimeImmutable> $months   the first day of each month, by the column where it starts
     * @param list<\DateTimeImmutable>      $weekdays the 7 days of the first week, which name the rows
     * @param ?TDay                         $lastDay  the most recent day, where the keyboard enters the calendar
     */
    private function __construct(
        public array $weeks,
        public array $months,
        public array $weekdays,
        public ?CalendarCell $lastDay,
    ) {}

    /**
     * @return list<array{month: ?\DateTimeImmutable, span: int}> the header of the columns, each month as wide as its
     *                                                            weeks
     */
    public function monthHeaders(): array
    {
        $columns = [...array_keys($this->months), \count($this->weeks)];
        $headers = 0 === $columns[0] ? [] : [['month' => null, 'span' => $columns[0]]];
        foreach (array_values($this->months) as $index => $month) {
            $headers[] = ['month' => $month, 'span' => $columns[$index + 1] - $columns[$index]];
        }

        return $headers;
    }

    /**
     * Whether the period holds days before the first day of the feed in the calendar, which the legend then names.
     */
    public function startsBeforeTheFirstDay(): bool
    {
        return array_any($this->weeks, static fn(array $week): bool => array_any(
            $week,
            static fn(?CalendarCell $day): bool => true === $day?->isBeforeTheFirstDay(),
        ));
    }

    /**
     * The first day of the last 12 months that end today. In two steps: on February 29, "-1 year +1 day" would skip
     * March 1.
     */
    public static function lastTwelveMonths(\DateTimeImmutable $today): \DateTimeImmutable
    {
        return $today->modify('+1 day')->modify('-1 year');
    }

    /**
     * A year, or the last 12 months, in the language of the site.
     *
     * @template TCell of CalendarCell
     *
     * @param ?int                                 $year  null for the last 12 months
     * @param \DateTimeImmutable                   $today in UTC, at midnight
     * @param \Closure(\DateTimeImmutable): ?TCell $dayOf
     *
     * @return self<TCell>
     */
    public static function ofYear(?int $year, \DateTimeImmutable $today, string $locale, \Closure $dayOf): self
    {
        $utc = new \DateTimeZone(self::UTC);
        [$from, $to] = null === $year
            ? [self::lastTwelveMonths($today), $today]
            : [new \DateTimeImmutable("{$year}-01-01", $utc), new \DateTimeImmutable("{$year}-12-31", $utc)];

        $firstWeekday = \IntlCalendar::createInstance(self::UTC, $locale)?->getFirstDayOfWeek();

        // From 1 for Sunday in ICU to 0 for Sunday in PHP.
        return self::of($from, $to, \is_int($firstWeekday) ? $firstWeekday - 1 : 1, $dayOf);
    }

    /**
     * @template TCell of CalendarCell
     *
     * @param int                                 $firstWeekday from 0 for Sunday to 6 for Saturday
     * @param \Closure(\DateTimeImmutable): ?TCell $dayOf
     *
     * @return self<TCell>
     */
    public static function of(
        \DateTimeImmutable $from,
        \DateTimeImmutable $to,
        int $firstWeekday,
        \Closure $dayOf,
    ): self {
        $start = $from->modify(\sprintf('-%d days', ((int) $from->format('w') - $firstWeekday + 7) % 7));

        $weeks = [];
        $months = [];
        for ($weekStart = $start; $weekStart <= $to; $weekStart = $weekStart->modify('+7 days')) {
            $week = [];
            for ($offset = 0; $offset < 7; ++$offset) {
                $day = $weekStart->modify("+{$offset} days");
                $inPeriod = $day >= $from && $day <= $to;
                $week[] = $inPeriod ? $dayOf($day) : null;
                if ($inPeriod && '1' === $day->format('j')) {
                    $months[\count($weeks)] = $day;
                }
            }

            $weeks[] = $week;
        }

        // A period of a year holds the first day of a month.
        if (array_key_first($months) >= self::MONTH_WIDTH) {
            $months = [0 => $from] + $months;
        }

        $days = array_filter(array_merge(...$weeks));

        return new self(
            $weeks,
            $months,
            array_map(
                static fn(int $offset): \DateTimeImmutable => $start->modify("+{$offset} days"),
                range(0, end: 6),
            ),
            [] === $days ? null : $days[array_key_last($days)],
        );
    }
}
