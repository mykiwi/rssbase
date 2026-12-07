<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\Feed\FeedFailure;
use App\Feed\Statistics\ReadingHistory;
use App\Feed\Statistics\ReadingState;
use PHPUnit\Framework\TestCase;

final class ReadingHistoryTest extends TestCase
{
    use BuildsReadingHistories;

    public function testADayIsReadFailedUnreadOrBeforeTheHistory(): void
    {
        $history = self::history([
            self::row('2026-12-01'),
            self::row('2026-12-02', readings: 3, unreachable: 1),
            self::row('2026-12-03', notFound: 1, unreachable: 2),
            self::row('2026-12-05'),
        ]);

        static::assertSame(
            [
                '2026-11-30' => 'before',
                '2026-12-01' => 'read',
                '2026-12-02' => 'failed',
                '2026-12-03' => 'failed',
                '2026-12-04' => 'unread',
                '2026-12-05' => 'read',
                '2026-12-06' => 'unread',
            ],
            self::states($history, '2026-11-30', '2026-12-06'),
        );
        static::assertSame(
            [FeedFailure::Unreachable, FeedFailure::NotFound],
            $history->dayOf(self::day('2026-12-03'))?->failures,
        );
    }

    public function testAFailedDayIsAsIntenseAsItsFailedReadingsAmongThoseOfTheFeed(): void
    {
        $history = self::history([
            self::row('2026-12-01', readings: 24),
            self::row('2026-12-02', readings: 24, unreachable: 1),
            self::row('2026-12-03', readings: 3, notFound: 1, unreachable: 2),
            self::row('2026-12-04', readings: 24, unreadable: 12),
        ]);

        static::assertSame(
            ['2026-12-01' => [0, 0], '2026-12-02' => [1, 1], '2026-12-03' => [3, 2], '2026-12-04' => [12, 4]],
            array_map(
                static fn(string $day): array => [
                    $history->dayOf(self::day($day))->count ?? -1,
                    $history->dayOf(self::day($day))->level ?? -1,
                ],
                array_combine(['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04'], [
                    '2026-12-01',
                    '2026-12-02',
                    '2026-12-03',
                    '2026-12-04',
                ]),
            ),
        );
    }

    public function testTodayTakesItsStateAtItsFirstReading(): void
    {
        $waiting = self::history([self::row('2026-12-06')]);
        $read = self::history([self::row('2026-12-06'), self::row('2026-12-07', unreadable: 1)]);

        static::assertNull($waiting->dayOf(self::day('2026-12-07')));
        static::assertSame('2026-12-06', $waiting->calendar(null, 'fr')->lastDay?->date->format('Y-m-d'));
        static::assertSame(ReadingState::Failed, $read->dayOf(self::day('2026-12-07'))?->state);
        static::assertNull($read->dayOf(self::day('2026-12-08')));
    }

    public function testTheYearsAreThoseWithReadingsOnceTheHistoryPassesTwelveMonths(): void
    {
        static::assertSame([2026, 2025], self::history([self::row('2025-06-01'), self::row('2026-12-01')])->years());
        static::assertSame([], self::history([self::row('2026-01-01')])->years());
    }

    public function testAFeedWithoutAReadingHasNoHistory(): void
    {
        static::assertNull(ReadingHistory::of([], failing: false, now: new \DateTimeImmutable(self::NOW)));
    }

    public function testTheCalendarNamesTheDaysBeforeTheHistory(): void
    {
        $history = self::history([self::row('2026-12-01')]);

        static::assertTrue($history->calendar(null, 'fr')->startsBeforeTheFirstDay());
        static::assertFalse($history->calendar(2027, 'fr')->startsBeforeTheFirstDay());
    }

    /**
     * @return array<string, string>
     */
    private static function states(ReadingHistory $history, string $from, string $to): array
    {
        $states = [];
        for ($day = self::day($from); $day <= self::day($to); $day = $day->modify('+1 day')) {
            $states[$day->format('Y-m-d')] = $history->dayOf($day)->state->value ?? 'none';
        }

        return $states;
    }

    private static function day(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day, new \DateTimeZone('UTC'));
    }
}
