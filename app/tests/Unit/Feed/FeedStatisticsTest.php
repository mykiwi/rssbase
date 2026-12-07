<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\Feed\Statistics\ActivityLevels;
use App\Feed\Statistics\FeedStatistics;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FeedStatisticsTest extends TestCase
{
    private const string TODAY = '2026-12-07 15:00:00';

    public function testAFeedWithoutArticlesHasNoStatistics(): void
    {
        static::assertNull(FeedStatistics::of([], [], new \DateTimeImmutable(self::TODAY)));
    }

    public function testTheSummaryCountsTheArticlesPerDaySinceTheFirstDayOfTheFeedTodayIncluded(): void
    {
        $statistics = self::statistics(['2026-12-01' => 3, '2026-12-07' => 4]);

        static::assertSame(7, $statistics->total);
        static::assertSame('2026-12-01', $statistics->firstDay->format('Y-m-d'));
        static::assertSame(1.0, $statistics->perDay());
        static::assertSame(2.0, self::statistics(['2026-12-07' => 2])->perDay());
    }

    /**
     * Quartiles of [1, 1, 1, 2, 3, 10]: 1, 1 and 2, the busiest day 10.
     */
    #[TestWith([0, 0])]
    #[TestWith([1, 1])]
    #[TestWith([2, 3])]
    #[TestWith([3, 4])]
    #[TestWith([10, 4])]
    public function testTheLevelOfADayFollowsTheQuartilesOfTheDaysOfTheFeed(int $count, int $level): void
    {
        static::assertSame($level, ActivityLevels::of([3, 1, 10, 1, 2, 1])->level($count));
    }

    public function testDaysOfAsManyArticlesEachShowAtTheTop(): void
    {
        static::assertSame(4, ActivityLevels::of([2, 2, 2])->level(2));
    }

    public function testTheYearsOfTheFeedShowOnceItIsOlderThanTwelveMonths(): void
    {
        static::assertSame([], self::statistics(['2025-12-08' => 1, '2026-12-01' => 1])->years());
        static::assertSame(
            [2026, 2025, 2023],
            self::statistics([
                '2023-05-01' => 1,
                '2025-12-07' => 1,
                '2026-12-01' => 1,
            ])->years(),
        );
    }

    /**
     * @param array<string, int> $days
     */
    private static function statistics(array $days): FeedStatistics
    {
        return FeedStatistics::of($days, [], new \DateTimeImmutable(self::TODAY)) ?? throw new \LogicException();
    }
}
