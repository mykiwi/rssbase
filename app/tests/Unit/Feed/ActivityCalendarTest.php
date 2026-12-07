<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\Feed\Statistics\ActivityCalendar;
use App\Feed\Statistics\CalendarDay;
use App\Feed\Statistics\FeedStatistics;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ActivityCalendarTest extends TestCase
{
    /**
     * A Monday: the 12 months start on 2025-12-08, a Monday as well.
     */
    private const string TODAY = '2026-12-07 15:00:00';

    /**
     * @param list<?string> $lastWeek
     */
    #[TestWith(['fr', 'Monday', '2025-12-08', ['2026-12-07', null, null, null, null, null, null]])]
    #[TestWith(['en', 'Sunday', null, ['2026-12-06', '2026-12-07', null, null, null, null, null]])]
    public function testTheLastTwelveMonthsEndTodayInWeeksThatStartOnTheFirstDayOfTheLanguage(
        string $locale,
        string $firstWeekday,
        ?string $firstCell,
        array $lastWeek,
    ): void {
        $calendar = self::calendar(['2025-01-15' => 1], year: null, locale: $locale);

        static::assertSame($firstWeekday, $calendar->weekdays[0]->format('l'));
        static::assertCount(53, $calendar->weeks);
        static::assertSame($firstCell, $calendar->weeks[0][0]?->date->format('Y-m-d'));
        static::assertSame('2025-12-08', array_key_first(self::days($calendar)));
        static::assertSame($lastWeek, array_map(static fn(?CalendarDay $day): ?string => $day?->date->format(
            'Y-m-d',
        ), $calendar->weeks[52]));
    }

    public function testTheNameOfAMonthSitsAboveTheWeekWhereItStartsAndTheFirstMonthWhenThereIsRoom(): void
    {
        $calendar = self::calendar(['2025-01-15' => 1], year: null, locale: 'fr');

        static::assertSame(
            ['2025-12-08', '2026-01-01', '2026-02-01'],
            array_map(
                static fn(\DateTimeImmutable $month): string => $month->format('Y-m-d'),
                \array_slice($calendar->months, offset: 0, length: 3),
            ),
        );
        static::assertSame([0, 3, 7], \array_slice(array_keys($calendar->months), offset: 0, length: 3));
    }

    public function testAYearOfTheFeedRunsFromJanuaryToDecember(): void
    {
        $calendar = self::calendar(['2024-06-01' => 2, '2025-03-04' => 5], year: 2025, locale: 'fr');

        $days = self::days($calendar);
        static::assertSame(['2025-01-01', '2025-12-31'], [array_key_first($days), array_key_last($days)]);
        static::assertCount(365, $days);
        static::assertSame([null, null], [$calendar->weeks[0][0], $calendar->weeks[0][1]]);
        static::assertSame(5, $days['2025-03-04']->count);
    }

    public function testTheDaysAfterTodayAreLeftEmpty(): void
    {
        static::assertSame(
            '2026-12-07',
            array_key_last(self::days(self::calendar(['2026-03-04' => 1], year: 2026, locale: 'fr'))),
        );
    }

    public function testTheDaysBeforeTheFirstArticleAreNotDaysWithoutArticles(): void
    {
        $days = self::days(self::calendar(['2026-11-03' => 2, '2026-11-05' => 1], year: null, locale: 'fr'));

        static::assertTrue($days['2026-11-02']->beforeTheFeed);
        static::assertFalse($days['2026-11-03']->beforeTheFeed);
        static::assertSame([false, 0, 0], [
            $days['2026-11-04']->beforeTheFeed,
            $days['2026-11-04']->count,
            $days['2026-11-04']->level,
        ]);
    }

    public function testOnFebruary29TheLastTwelveMonthsStartOnMarch1(): void
    {
        $statistics = FeedStatistics::of(['2027-06-01' => 1], [], new \DateTimeImmutable('2028-02-29 10:00:00'));
        $days = self::days($statistics?->calendar(year: null, locale: 'fr') ?? throw new \LogicException());

        static::assertSame(['2027-03-01', '2028-02-29'], [array_key_first($days), array_key_last($days)]);
        static::assertCount(366, $days);
    }

    /**
     * @param array<string, int> $days
     *
     * @return ActivityCalendar<CalendarDay>
     */
    private static function calendar(array $days, ?int $year, string $locale): ActivityCalendar
    {
        $statistics = FeedStatistics::of($days, [], new \DateTimeImmutable(self::TODAY)) ?? throw new \LogicException();

        return $statistics->calendar($year, $locale);
    }

    /**
     * @param ActivityCalendar<CalendarDay> $calendar
     *
     * @return array<string, CalendarDay> the days of the period, in order
     */
    private static function days(ActivityCalendar $calendar): array
    {
        $days = [];
        foreach ($calendar->weeks as $week) {
            foreach (array_filter($week) as $day) {
                $days[$day->date->format('Y-m-d')] = $day;
            }
        }

        return $days;
    }
}
