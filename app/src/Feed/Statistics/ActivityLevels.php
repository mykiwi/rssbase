<?php

declare(strict_types=1);

namespace App\Feed\Statistics;

/**
 * The intensity of a day of the activity calendar, from 0, no article, to 4, set by the days of the feed itself: a
 * blog and a daily newspaper each show their highs and their lows. The failed readings of a day in the history of the
 * readings of a feed take their intensity the same way.
 */
final readonly class ActivityLevels
{
    /**
     * @param list<int> $quartiles of the days that have articles
     */
    private function __construct(
        private array $quartiles,
        private int $busiest,
    ) {}

    /**
     * @param non-empty-list<int> $counts the articles of each day that has some
     */
    public static function of(array $counts): self
    {
        sort($counts);
        $last = \count($counts) - 1;

        return new self(
            array_map(static fn(int $quarter): int => $counts[intdiv($last * $quarter, num2: 4)], [1, 2, 3]),
            $counts[$last],
        );
    }

    /**
     * The busiest days, and the days above the third quartile, reach 4: when all the days have as many articles, each
     * shows at the top.
     */
    public function level(int $count): int
    {
        if ($count <= 0) {
            return 0;
        }

        if ($count >= $this->busiest) {
            return 4;
        }

        return 1 + \count(array_filter($this->quartiles, static fn(int $quartile): bool => $count > $quartile));
    }
}
