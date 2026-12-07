<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\Feed\Statistics\ReadingHistory;

/**
 * The history of the readings of a feed, from rows of feed_reading_day, seen on 2026-12-07.
 */
trait BuildsReadingHistories
{
    private const string NOW = '2026-12-07T15:00:00Z';

    /**
     * @param list<array{day: string, readings: int, unreachable: int, unreadable: int, not_found: int}> $rows
     * @param bool                                                                              $failing whether the
     *                                                                                                   last
     *                                                                                                   reading
     *                                                                                                   failed
     */
    private static function history(array $rows, bool $failing = false): ReadingHistory
    {
        return ReadingHistory::of($rows, $failing, new \DateTimeImmutable(self::NOW)) ?? throw new \LogicException();
    }

    /**
     * @return array{day: string, readings: int, unreachable: int, unreadable: int, not_found: int}
     */
    private static function row(
        string $day,
        int $readings = 1,
        int $unreachable = 0,
        int $unreadable = 0,
        int $notFound = 0,
    ): array {
        return [
            'day' => $day,
            'readings' => max($readings, $unreachable + $unreadable + $notFound),
            'unreachable' => $unreachable,
            'unreadable' => $unreadable,
            'not_found' => $notFound,
        ];
    }
}
