<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\Feed\EntryDate;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class EntryDateTest extends TestCase
{
    #[TestWith(['Tue, 24 Nov 2026 10:30:00 GMT', '2026-11-24T10:30:00+00:00'])]
    #[TestWith(['24 Nov 26 10:30 EST', '2026-11-24T15:30:00+00:00'])]
    #[TestWith(['Sun, 24 Nov 2026 10:30:00 UT', '2026-11-24T10:30:00+00:00'])]
    #[TestWith(['Tue, 4 Nov 1997 10:30:00 Z', '1997-11-04T10:30:00+00:00'])]
    #[TestWith(['2026-11-24T10:30:00.123+05:30', '2026-11-24T05:00:00+00:00'])]
    #[TestWith(['2026-11-24', '2026-11-24T00:00:00+00:00'])]
    public function testADateOfRssOrAtomIsRead(string $text, string $expected): void
    {
        static::assertSame($expected, EntryDate::read($text)?->format(\DATE_ATOM));
    }

    #[TestWith(['tomorrow'])]
    #[TestWith(['now'])]
    #[TestWith(['30 Feb 2026 10:00:00 GMT'])]
    #[TestWith(['2026-13-01T00:00:00Z'])]
    #[TestWith(['last week'])]
    #[TestWith([''])]
    public function testATextThatIsNoDateIsRefused(string $text): void
    {
        static::assertNull(EntryDate::read($text));
    }
}
