<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\Feed\Announced\AnnouncedFeeds;
use App\Feed\Icon\FindSiteIcon;
use App\Feed\Icon\SiteIcons;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;

final class SiteHomeTest extends KernelTestCase
{
    use GetsServices;

    private const string SITE = 'https://elsewhere.fake.test';

    #[\Override]
    protected function setUp(): void
    {
        $this->cache()->clear();
    }

    public function testTheReadingOfTheIconKeepsTheFeedsThatTheHomePageAnnouncesInItsOrder(): void
    {
        FakeWeb::page(self::SITE . '/', [
            'Posts' => self::SITE . '/feed.xml',
            'Comments' => self::SITE . '/comments/feed.xml',
        ]);

        self::service(MessageBusInterface::class)->dispatch(new FindSiteIcon(self::SITE));

        static::assertSame(
            [
                ['url' => self::SITE . '/feed.xml', 'title' => 'Posts'],
                ['url' => self::SITE . '/comments/feed.xml', 'title' => 'Comments'],
            ],
            self::service(SiteIcons::class)->feedsOf(self::SITE),
        );
        static::assertSame(self::SITE . '/favicon.ico', self::service(SiteIcons::class)->of(self::SITE));
    }

    public function testAHomePageWithoutFeedsOrThatDoesNotAnswerKeepsNone(): void
    {
        FakeWeb::page(self::SITE . '/');
        FakeAtProtoNetwork::makeUnreachable('gone.fake.test');

        self::service(MessageBusInterface::class)->dispatch(new FindSiteIcon(self::SITE));
        self::service(MessageBusInterface::class)->dispatch(new FindSiteIcon('https://gone.fake.test'));

        static::assertSame([], self::service(SiteIcons::class)->feedsOf(self::SITE));
        static::assertSame([], self::service(SiteIcons::class)->feedsOf('https://gone.fake.test'));
        static::assertSame(
            'https://gone.fake.test/favicon.ico',
            self::service(SiteIcons::class)->of('https://gone.fake.test'),
        );
    }

    public function testAHomePageKeepsTheFirstFeedsOfALongList(): void
    {
        $feeds = [];
        foreach (range(1, AnnouncedFeeds::MAX + 5) as $section) {
            $feeds["Section {$section}"] = self::SITE . "/section/{$section}.xml";
        }

        FakeWeb::page(self::SITE . '/', $feeds);

        self::service(MessageBusInterface::class)->dispatch(new FindSiteIcon(self::SITE));

        $kept = self::service(SiteIcons::class)->feedsOf(self::SITE) ?? [];
        static::assertCount(AnnouncedFeeds::MAX, $kept);
        static::assertSame('Section 1', $kept[0]['title']);
    }

    public function testAnIconKeptBeforeTheFeedsStillShowsAndItsFeedsAreUnknown(): void
    {
        $cache = $this->cache();
        $cache->save($cache->getItem(hash('xxh128', self::SITE))->set(self::SITE . '/icon.png'));

        static::assertTrue(self::service(SiteIcons::class)->knows(self::SITE));
        static::assertSame(self::SITE . '/icon.png', self::service(SiteIcons::class)->of(self::SITE));
        static::assertNull(self::service(SiteIcons::class)->feedsOf(self::SITE));
        static::assertNull(self::service(SiteIcons::class)->feedsOf('https://unknown.fake.test'));
    }

    private function cache(): CacheItemPoolInterface
    {
        $cache = self::getContainer()->get('cache.site_icons');
        static::assertInstanceOf(CacheItemPoolInterface::class, $cache);

        return $cache;
    }
}
