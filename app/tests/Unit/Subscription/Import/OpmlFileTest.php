<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription\Import;

use App\Subscription\Import\OpmlFeed;
use App\Subscription\Import\OpmlFile;
use PHPUnit\Framework\TestCase;

final class OpmlFileTest extends TestCase
{
    public function testAnExportOfFreshRssGivesItsFeedsInTheirFolders(): void
    {
        $file = OpmlFile::read(self::fixture('freshrss.opml'));
        static::assertNotNull($file);

        static::assertSame(
            [
                ['https://blog-a.fake.test/feed.xml',          'Blog A',    'Blogs'],
                ['https://blog-b.fake.test/atom.xml',          'Blog B',    'Blogs'],
                ['https://letter.fake.test/feed?token=s3cr3t', 'My letter', 'Perso'],
                ['https://site.fake.test/',                    'A site',    'News'],
                ['https://gone.fake.test/feed.xml',            'Gone',      'News'],
            ],
            self::rows($file),
        );
        static::assertSame(0, $file->invalid);
    }

    public function testAnExportOfMinifluxGivesItsFeedsInTheirFolders(): void
    {
        $file = OpmlFile::read(self::fixture('miniflux.opml'));
        static::assertNotNull($file);

        static::assertSame(
            [
                ['https://blog-a.fake.test/feed.xml', 'Blog A', 'All'],
                ['https://blog-b.fake.test/atom.xml', 'Blog B', 'All'],
                ['https://old.fake.test/feed.xml',    'Moved',  'Tech'],
            ],
            self::rows($file),
        );
    }

    public function testAFeedOutsideAFolderHasNoFolder(): void
    {
        $file = self::read('<outline text="Loose" xmlUrl="https://loose.fake.test/feed.xml"/>');

        static::assertSame([['https://loose.fake.test/feed.xml', 'Loose', null]], self::rows($file));
    }

    public function testTheNearestFolderHoldsAFeed(): void
    {
        $file = self::read(
            '<outline text="Outer"><outline text="Inner">'
            . '<outline text="Deep" xmlUrl="https://deep.fake.test/feed.xml"/>'
            . '</outline></outline>',
        );

        static::assertSame([['https://deep.fake.test/feed.xml', 'Deep', 'Inner']], self::rows($file));
    }

    public function testTheTitleOfAFeedIsItsTitleThenItsText(): void
    {
        $file = self::read(
            '<outline title="  The   title " text="The text" xmlUrl="https://a.fake.test/feed.xml"/>'
            . '<outline title=" " text="Only text" xmlUrl="https://b.fake.test/feed.xml"/>'
            . '<outline xmlUrl="https://c.fake.test/feed.xml"/>',
        );

        static::assertSame(
            [
                ['https://a.fake.test/feed.xml', 'The title', null],
                ['https://b.fake.test/feed.xml', 'Only text', null],
                ['https://c.fake.test/feed.xml', null,        null],
            ],
            self::rows($file),
        );
    }

    public function testAFeedListedTwiceUnderTwoFormsOfItsAddressIsKeptInItsFirstFolderWithBothFolders(): void
    {
        $file = self::read(
            '<outline text="First"><outline text="A" xmlUrl="https://a.fake.test/feed.xml"/></outline>'
            . '<outline text="Second"><outline text="A again" xmlUrl="http://a.fake.test:80/feed.xml/#top"/></outline>'
            . '<outline text="First"><outline text="A once more" xmlUrl="https://a.fake.test/feed.xml"/></outline>',
        );

        static::assertSame([['https://a.fake.test/feed.xml', 'A', 'First']], self::rows($file));
        static::assertSame(['First', 'Second'], $file->feeds[0]->folders ?? null);
    }

    private static function read(string $outlines): OpmlFile
    {
        return (
            OpmlFile::read(
                "<?xml version=\"1.0\"?><opml version=\"2.0\"><body>{$outlines}</body></opml>",
            ) ?? self::fail('The OPML was refused.')
        );
    }

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(\dirname(__DIR__, levels: 3) . "/Fixtures/opml/{$name}");
    }

    /**
     * @return list<array{string, ?string, ?string}>
     */
    private static function rows(OpmlFile $file): array
    {
        return array_map(static fn(OpmlFeed $feed): array => [
            $feed->address->value,
            $feed->title,
            $feed->folder,
        ], $file->feeds);
    }
}
