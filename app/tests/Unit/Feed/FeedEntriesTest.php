<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\Feed\FeedAddress;
use App\Feed\FeedDocument;
use App\Feed\FeedEntry;
use PHPUnit\Framework\TestCase;

final class FeedEntriesTest extends TestCase
{
    public function testAnRssItemGivesItsLinkTitleDateAuthorAndContent(): void
    {
        $entries = self::entries(
            '<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" '
            . 'xmlns:dc="http://purl.org/dc/elements/1.1/"><channel><title>Blog</title><item>'
            . '<title>Fish &amp;amp; chips</title><link>/posts/1</link><guid isPermaLink="false">post-1</guid>'
            . '<pubDate>Tue, 24 Nov 2026 10:30:00 +0100</pubDate><dc:creator>Ada</dc:creator>'
            . '<description>A summary</description><content:encoded><![CDATA[<p>The <b>whole</b> post</p>]]></content:encoded>'
            . '</item></channel></rss>',
        );

        static::assertCount(1, $entries);
        static::assertSame('https://example.com/posts/1', $entries[0]->url);
        static::assertSame('Fish & chips', $entries[0]->title);
        static::assertSame('2026-11-24T09:30:00+00:00', $entries[0]->publishedAt?->format(\DATE_ATOM));
        static::assertSame('Ada', $entries[0]->author);
        static::assertSame('<p>The <b>whole</b> post</p>', $entries[0]->content);
        static::assertSame(hash('sha256', data: 'id:post-1', binary: true), $entries[0]->identity);
    }

    public function testAnRssItemWithoutContentGivesItsDescription(): void
    {
        $entries = self::entries(
            '<rss><channel><item><title>A</title><description>&lt;p&gt;Hello&lt;/p&gt;</description></item></channel></rss>',
        );

        static::assertSame('<p>Hello</p>', $entries[0]->content);
    }

    public function testThePermalinkGuidOfAnRssItemIsItsLinkWhenItHasNone(): void
    {
        $entries = self::entries(
            '<rss><channel><item><guid>https://example.com/p/2</guid><title>A</title></item></channel></rss>',
        );

        static::assertSame('https://example.com/p/2', $entries[0]->url);
    }

    public function testAnAtomEntryGivesItsLinkTitleDateAuthorAndContent(): void
    {
        $entries = self::entries(
            '<feed xmlns="http://www.w3.org/2005/Atom"><title>Blog</title><author><name>Feed author</name></author>'
            . '<entry><id>urn:uuid:1</id><title type="html">&lt;em&gt;Big&lt;/em&gt; news</title>'
            . '<link rel="edit" href="/edit/1"/><link href="/news/1"/>'
            . '<updated>2026-11-25T08:00:00Z</updated><published>2026-11-24T23:15:00-02:00</published>'
            . '<summary>Short</summary><content type="html">&lt;p&gt;Long&lt;/p&gt;</content></entry></feed>',
        );

        static::assertSame('https://example.com/news/1', $entries[0]->url);
        static::assertSame('Big news', $entries[0]->title);
        static::assertSame('2026-11-25T01:15:00+00:00', $entries[0]->publishedAt?->format(\DATE_ATOM));
        static::assertSame('Feed author', $entries[0]->author);
        static::assertSame('<p>Long</p>', $entries[0]->content);
    }

    public function testAnAtomEntryWithoutPublicationDateIsDatedByItsUpdate(): void
    {
        $entries = self::entries(
            '<feed xmlns="http://www.w3.org/2005/Atom"><entry><id>1</id><title>A</title>'
            . '<updated>2026-11-25T08:00:00Z</updated><summary>Short</summary></entry></feed>',
        );

        static::assertSame('2026-11-25T08:00:00+00:00', $entries[0]->publishedAt?->format(\DATE_ATOM));
        static::assertSame('Short', $entries[0]->content);
    }

    public function testTheTextAndXhtmlContentsOfAtomBecomeHtml(): void
    {
        $entries = self::entries(
            '<feed xmlns="http://www.w3.org/2005/Atom"><entry><id>1</id><content>1 &lt; 2'
            . "\n"
            . 'done</content></entry>'
            . '<entry><id>2</id><content type="xhtml"><div xmlns="http://www.w3.org/1999/xhtml"><p>Hi</p></div></content>'
            . '</entry></feed>',
        );

        static::assertSame("1 &lt; 2<br>\ndone", $entries[0]->content);
        // The namespace of the div stays on its children, and the attributes of the display remove it.
        static::assertMatchesRegularExpression('~^<p[^>]*>Hi</p>$~', $entries[1]->content ?? '');
    }

    public function testAnEntryWithoutIdIsIdentifiedByItsLinkThenByItsTitleAndContent(): void
    {
        $entries = self::entries(
            '<rss><channel><item><link>https://example.com/a</link></item>'
            . '<item><title>Only a title</title></item><item><description> </description></item></channel></rss>',
        );

        static::assertCount(2, $entries);
        static::assertSame(hash('sha256', data: 'link:https://example.com/a', binary: true), $entries[0]->identity);
        static::assertSame(hash('sha256', data: "text:Only a title\n", binary: true), $entries[1]->identity);
    }

    public function testAnEntryThatTheFeedRepeatsIsKeptOnce(): void
    {
        $entries = self::entries(
            '<rss><channel><item><guid>a</guid><title>First</title></item><item><guid>a</guid><title>Again</title></item>'
            . '</channel></rss>',
        );

        static::assertCount(1, $entries);
        static::assertSame('First', $entries[0]->title);
    }

    public function testTheEntriesOfAFeedAndTheirContentAreBounded(): void
    {
        $items =
            '<item><guid>long</guid><description>'
            . str_repeat('é', times: FeedDocument::MAX_CONTENT_BYTES)
            . '</description></item>';
        for ($index = 0; $index < (FeedDocument::MAX_ENTRIES + 10); ++$index) {
            $items .= "<item><guid>{$index}</guid></item>";
        }

        $entries = self::entries("<rss><channel>{$items}</channel></rss>");

        static::assertCount(FeedDocument::MAX_ENTRIES, $entries);
        static::assertSame(FeedDocument::MAX_CONTENT_BYTES, \strlen($entries[0]->content ?? ''));
        static::assertTrue(mb_check_encoding($entries[0]->content ?? '', encoding: 'UTF-8'));
    }

    /**
     * @return list<FeedEntry>
     */
    private static function entries(string $content): array
    {
        $feed = FeedDocument::read(
            $content,
            FeedAddress::tryFrom('https://example.com/feed.xml') ?? throw new \LogicException(),
        );

        return $feed->entries ?? throw new \LogicException('Not a feed.');
    }
}
