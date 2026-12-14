<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\Feed\SilentFeed;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * A feed is silent when its last article is older than the same day 3 months earlier, in UTC.
 */
final class SilentFeedTest extends TestCase
{
    #[TestWith(['2026-12-14 12:00:00 UTC', '2026-09-14'])]
    #[TestWith(['2027-05-31 12:00:00 UTC', '2027-02-28'])]
    #[TestWith(['2028-05-31 12:00:00 UTC', '2028-02-29'])]
    #[TestWith(['2026-12-31 12:00:00 UTC', '2026-09-30'])]
    #[TestWith(['2026-12-01 00:30:00 Europe/Paris', '2026-08-30'])]
    public function testThe3MonthsEndOnTheSameDayOrTheLastDayOfAShorterMonth(string $now, string $before): void
    {
        static::assertSame($before, SilentFeed::before(new \DateTimeImmutable($now)));
    }
}
