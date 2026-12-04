<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription\Import;

use App\Subscription\Import\OpmlFeed;
use App\Subscription\Import\OpmlFile;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class OpmlFileRefusalTest extends TestCase
{
    public function testAnAddressThatNamesNoFeedIsCountedAndLeftOut(): void
    {
        $file = OpmlFile::read(self::opml(
            '<outline text="Kept" xmlUrl=" https://kept.fake.test/feed.xml "/>'
            . '<outline text="Script" xmlUrl="javascript:alert(1)"/>'
            . '<outline text="Ftp" xmlUrl="ftp://files.fake.test/feed.xml"/>'
            . '<outline text="Secret" xmlUrl="https://user:password@private.fake.test/feed.xml"/>'
            . '<outline text="Empty" xmlUrl=""/>',
        ));
        static::assertNotNull($file);

        static::assertSame(
            ['https://kept.fake.test/feed.xml'],
            array_map(static fn(OpmlFeed $feed): string => $feed->address->value, $file->feeds),
        );
        static::assertSame(4, $file->invalid);
    }

    public function testAnOpmlWithoutFeedsGivesNone(): void
    {
        $file = OpmlFile::read(self::opml('<outline text="An empty folder"/>'));
        static::assertNotNull($file);

        static::assertSame([], $file->feeds);
        static::assertSame(0, $file->invalid);
    }

    #[TestWith([''])]
    #[TestWith(['not xml at all'])]
    #[TestWith(['<?xml version="1.0"?><rss version="2.0"><channel><title>A</title></channel></rss>'])]
    #[TestWith(['<?xml version="1.0"?><opml version="2.0"><head><title>No body</title></head></opml>'])]
    public function testAContentThatIsNoOpmlIsRefused(string $content): void
    {
        static::assertNull(OpmlFile::read($content));
    }

    public function testADocumentTypeIsRefused(): void
    {
        $content =
            '<?xml version="1.0"?><!DOCTYPE opml [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;">]>'
            . '<opml version="2.0"><body><outline text="&b;" xmlUrl="https://a.fake.test/feed.xml"/></body></opml>';

        static::assertNull(OpmlFile::read($content));
    }

    private static function opml(string $outlines): string
    {
        return "<?xml version=\"1.0\"?><opml version=\"2.0\"><body>{$outlines}</body></opml>";
    }
}
