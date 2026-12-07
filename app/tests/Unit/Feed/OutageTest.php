<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\Feed\FeedFailure;
use App\Feed\Statistics\Outage;
use PHPUnit\Framework\TestCase;

final class OutageTest extends TestCase
{
    use BuildsReadingHistories;

    public function testAnOutageIsTheFailedDaysInARowThatADayReadOrUnreadEnds(): void
    {
        $history = self::history([
            self::row('2026-12-01', unreachable: 1),
            self::row('2026-12-02', unreachable: 1, notFound: 1),
            self::row('2026-12-04', unreadable: 1),
            self::row('2026-12-05'),
            self::row('2026-12-06', unreachable: 1),
        ], failing: true);

        static::assertSame(
            [
                ['2026-12-06', '2026-12-06', [FeedFailure::Unreachable], true],
                ['2026-12-04', '2026-12-04', [FeedFailure::Unreadable], false],
                ['2026-12-01', '2026-12-02', [FeedFailure::Unreachable, FeedFailure::NotFound], false],
            ],
            self::outages($history->outages(null, limit: 5)),
        );
    }

    public function testAnOutageGoesOnWhileTheLastReadingFailsAndNoDayEndsIt(): void
    {
        $failing = [self::row('2026-12-06', unreachable: 1), self::row('2026-12-07', unreachable: 1)];
        $readToday = self::history([self::row('2026-12-06', unreachable: 1), self::row('2026-12-07')], failing: true);
        $unreadSince = self::history([self::row('2026-12-05', unreachable: 1)], failing: true);
        // A failure at 3:00 then readings that succeed: a failed day, but the feed answers again.
        $answersAgain = self::history([
            self::row('2026-12-06', unreachable: 1),
            self::row('2026-12-07', readings: 9, unreachable: 1),
        ]);
        $failedYesterdayOnce = self::history([self::row('2026-12-06', readings: 24, unreachable: 1)]);

        static::assertTrue(self::history($failing, failing: true)->outages(null, limit: 5)[0]->ongoing);
        static::assertFalse($readToday->outages(null, limit: 5)[0]->ongoing);
        static::assertFalse($unreadSince->outages(null, limit: 5)[0]->ongoing);
        static::assertFalse($answersAgain->outages(null, limit: 5)[0]->ongoing);
        static::assertFalse($failedYesterdayOnce->outages(null, limit: 5)[0]->ongoing);
    }

    public function testTheOutagesOfAPeriodAreTheMostRecentWithADayInIt(): void
    {
        $rows = [self::row('2025-03-10', unreachable: 1), self::row('2025-12-07', unreachable: 1)];
        $rows[] = self::row('2025-12-08', unreachable: 1);
        foreach (['2026-01-05', '2026-02-05', '2026-03-05', '2026-04-05', '2026-05-05', '2026-06-05'] as $day) {
            $rows[] = self::row($day, unreadable: 1);
        }

        $history = self::history($rows);

        static::assertSame(
            ['2026-06-05', '2026-05-05', '2026-04-05', '2026-03-05', '2026-02-05'],
            array_map(
                static fn(Outage $outage): string => $outage->first->format('Y-m-d'),
                $history->outages(null, limit: 5),
            ),
        );
        static::assertSame(
            ['2025-12-07', '2025-03-10'],
            array_map(
                static fn(Outage $outage): string => $outage->first->format('Y-m-d'),
                $history->outages(2025, limit: 5),
            ),
        );
        static::assertSame(
            ['2025-12-07'],
            array_map(
                static fn(Outage $outage): string => $outage->first->format('Y-m-d'),
                \array_slice($history->outages(null, limit: 10), offset: -1),
            ),
        );
    }

    /**
     * @param list<Outage> $outages
     *
     * @return list<array{string, string, list<FeedFailure>, bool}>
     */
    private static function outages(array $outages): array
    {
        return array_map(static fn(Outage $outage): array => [
            $outage->first->format('Y-m-d'),
            $outage->last->format('Y-m-d'),
            $outage->failures,
            $outage->ongoing,
        ], $outages);
    }
}
