<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\Feed\FeedAddress;
use App\Feed\FeedDocument;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FeedDocumentTest extends TestCase
{
    public function testAnRssFeedGivesItsTitleAndItsSite(): void
    {
        $feed = self::read(
            '<?xml version="1.0"?><rss version="2.0"><channel><title> The   Blog </title>'
            . '<link>https://blog.example/</link></channel></rss>',
        );
        static::assertNotNull($feed);

        static::assertSame('The Blog', $feed->title);
        static::assertSame('https://blog.example/', $feed->siteUrl);
        static::assertSame('https://example.com/feeds/main.xml', $feed->address->value);
    }

    public function testAnAtomFeedGivesItsTitleAndTheLinkToItsSite(): void
    {
        $feed = self::read(
            '<feed xmlns="http://www.w3.org/2005/Atom"><title type="html">News &amp; notes</title>'
            . '<link rel="self" href="/feeds/main.xml"/><link rel="alternate" href="/blog/"/></feed>',
        );
        static::assertNotNull($feed);

        static::assertSame('News & notes', $feed->title);
        static::assertSame('https://example.com/blog/', $feed->siteUrl);
    }

    public function testTheSiteOfAnAtomFeedIsItsLinkWithoutRelation(): void
    {
        $feed = self::read(
            '<feed xmlns="http://www.w3.org/2005/Atom"><title>A</title><link href="https://a.example/"/></feed>',
        );
        static::assertNotNull($feed);

        static::assertSame('https://a.example/', $feed->siteUrl);
    }

    public function testAFeedWithoutTitleOrSiteIsStillAFeed(): void
    {
        $feed = self::read('<rss version="2.0"><channel><link>javascript:alert(1)</link></channel></rss>');

        static::assertNotNull($feed);
        static::assertNull($feed->title);
        static::assertNull($feed->siteUrl);
    }

    /**
     * The record would otherwise name the feed itself as its site.
     */
    #[TestWith(['<rss version="2.0"><channel><title>A</title></channel></rss>'])]
    #[TestWith(['<rss version="2.0"><channel><title>A</title><link> </link></channel></rss>'])]
    #[TestWith(['<feed xmlns="http://www.w3.org/2005/Atom"><title>A</title><link rel="self" href="/f.xml"/></feed>'])]
    public function testAFeedWithoutALinkToItsSiteHasNoSite(string $content): void
    {
        $feed = self::read($content);
        static::assertNotNull($feed);

        static::assertNull($feed->siteUrl);
    }

    public function testATitleLongerThanTheLexiconAllowsIsCut(): void
    {
        $feed = self::read('<rss><channel><title>' . str_repeat('é', times: 600) . '</title></channel></rss>');
        static::assertNotNull($feed);

        static::assertSame(512, grapheme_strlen($feed->title ?? ''));
    }

    /**
     * 300 graphemes of 25 bytes each: fewer graphemes than the limit, more bytes. 204 of them fit in 5120 bytes.
     */
    public function testATitleLongerInBytesThanTheLexiconAllowsIsCutBetweenGraphemes(): void
    {
        $family = "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}\u{200D}\u{1F466}";
        $feed = self::read('<rss><channel><title>' . str_repeat($family, times: 300) . '</title></channel></rss>');
        static::assertNotNull($feed);

        static::assertSame(str_repeat($family, times: 204), $feed->title);
    }

    #[TestWith(['<rss><channel><title>Broken</channel>'])]
    #[TestWith(['<!doctype html><html><head><title>A page</title></head></html>'])]
    #[TestWith(['<rss><item><title>No channel</title></item></rss>'])]
    #[TestWith(['<feed><title>Atom without its namespace</title></feed>'])]
    #[TestWith(['{"version": "https://jsonfeed.org/version/1.1"}'])]
    #[TestWith([''])]
    public function testThisIsNotAFeed(string $content): void
    {
        static::assertNull(self::read($content));
    }

    public function testAnExternalEntityIsNotLoaded(): void
    {
        $feed = self::read(\sprintf(
            '<?xml version="1.0"?><!DOCTYPE rss [<!ENTITY secret SYSTEM "file://%s">]>'
            . '<rss><channel><title>before&secret;after</title></channel></rss>',
            __FILE__,
        ));
        static::assertNotNull($feed);

        static::assertSame('beforeafter', $feed->title);
    }

    private static function read(string $content): ?\App\Feed\Feed
    {
        return FeedDocument::read(
            $content,
            FeedAddress::tryFrom('https://example.com/feeds/main.xml') ?? throw new \LogicException(),
        );
    }
}
