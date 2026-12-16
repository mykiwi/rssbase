<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription;

use App\Article\ArticleLine;
use App\Article\FeedOfLine;
use App\Article\ListCursor;
use App\Article\ReadingState;
use App\Feed\FeedAddress;
use App\Subscription\FollowedSites;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class FollowedSitesTest extends TestCase
{
    #[TestWith(['https://blog.test/', 'https://blog.test/a-post'])]
    #[TestWith(['https://blog.test', 'https://blog.test/a-post'])]
    #[TestWith(['https://www.blog.test/', 'https://blog.test/a-post'])]
    #[TestWith(['https://blog.test/', 'https://www.blog.test/a-post'])]
    #[TestWith(['http://blog.test/', 'https://blog.test/a-post'])]
    #[TestWith(['https://blog.test/', 'https://blog.test/'])]
    #[TestWith(['https://video.test/channel/abc', 'https://video.test/channel/abc/videos/1'])]
    #[TestWith(['https://video.test/channel/abc/', 'https://video.test/channel/abc'])]
    #[TestWith(['https://bücher.test/', 'https://xn--bcher-kva.test/a'])]
    public function testASiteHoldsTheAddressesUnderItsPath(string $site, string $article): void
    {
        static::assertTrue(self::following(siteUrl: $site)->cover(self::line($article)));
    }

    #[TestWith(['https://blog.test/', 'https://news.blog.test/a-post'])]
    #[TestWith(['https://video.test/channel/abc', 'https://video.test/watch?v=1'])]
    #[TestWith(['https://video.test/channel/abc', 'https://video.test/channel/abcdef'])]
    #[TestWith(['https://example.test/blog', 'https://example.test/blog-old/a'])]
    #[TestWith(['https://example.test/blog', 'https://example.test/'])]
    public function testASiteDoesNotHoldAnotherHostNorAnotherPath(string $site, string $article): void
    {
        static::assertFalse(self::following(siteUrl: $site)->cover(self::line($article)));
    }

    #[TestWith([null])]
    #[TestWith(['/blog'])]
    #[TestWith(['mailto:news@elsewhere.test'])]
    public function testAFeedWithoutTheAddressOfItsSiteHoldsItsWholeHost(?string $siteUrl): void
    {
        $followed = self::following($siteUrl, url: 'https://www.elsewhere.test/feeds/all.xml');

        static::assertTrue($followed->cover(self::line('https://elsewhere.test/2026/a-post')));
        static::assertFalse($followed->cover(self::line('https://other.test/a-post')));
    }

    public function testAnAnnouncedFeedThatTheAccountFollowsCoversTheLineWhateverItsSite(): void
    {
        $followed = self::following(siteUrl: 'https://feeds.test/', url: 'https://feeds.test/channel/abc.xml');

        static::assertTrue($followed->cover(self::line('https://video.test/watch?v=1', [
            ['url' => 'https://video.test/comments.xml', 'title' => 'Comments'],
            ['url' => 'https://feeds.test/channel/abc.xml', 'title' => 'Channel'],
        ])));
        static::assertFalse($followed->cover(self::line('https://video.test/watch?v=1', [
            ['url' => 'https://feeds.test/channel/other.xml', 'title' => 'Another channel'],
        ])));
    }

    public function testNoFollowedFeedCoversNothing(): void
    {
        static::assertFalse(FollowedSites::of([])->cover(self::line('https://blog.test/a-post')));
        static::assertFalse(self::following(siteUrl: 'https://blog.test/')->cover(self::line(null)));
    }

    private static function following(?string $siteUrl, string $url = 'https://feeds.test/followed.xml'): FollowedSites
    {
        $address = FeedAddress::tryFrom($url) ?? throw new \LogicException();

        return FollowedSites::of([['record_key' => $address->recordKey(), 'url' => $url, 'site_url' => $siteUrl]]);
    }

    /**
     * @param list<array{url: string, title: string}> $feeds
     */
    private static function line(
        ?string $url,
        array $feeds = [['url' => 'https://x.test/feed', 'title' => 'X']],
    ): ArticleLine {
        return new ArticleLine(
            new ListCursor(new \DateTimeImmutable('2026-12-01 10:00:00'), Uuid::v7()),
            'A post',
            $url,
            null,
            null,
            new FeedOfLine('aaaa', 'Links', null, 'https://links.test/'),
            ReadingState::Unread,
            false,
            false,
            announcedFeeds: $feeds,
        );
    }
}
