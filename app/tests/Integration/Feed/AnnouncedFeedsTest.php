<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\Feed\Announced\SearchAnnouncedFeedsHandler;
use App\Feed\Icon\SiteIcons;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class AnnouncedFeedsTest extends KernelTestCase
{
    use SearchesAnnouncedFeeds;

    public function testAnArticleTakesTheFeedsThatItsPageAnnouncesInTheirOrder(): void
    {
        FakeWeb::page('https://elsewhere.fake.test/story', [
            'Posts' => 'https://elsewhere.fake.test/feed.xml',
            'Comments on this story' => 'https://elsewhere.fake.test/story/comments.xml',
        ]);
        $this->readInTheCategory([self::entry('story', 'https://elsewhere.fake.test/story')]);

        static::assertSame(
            [
                'story' => [
                    ['url' => 'https://elsewhere.fake.test/feed.xml', 'title' => 'Posts'],
                    ['url' => 'https://elsewhere.fake.test/story/comments.xml', 'title' => 'Comments on this story'],
                ],
            ],
            $this->announced(),
        );
    }

    public function testAPageWithoutFeedTakesTheFeedsOfTheHomePageOfItsSiteWhichTheCacheKeeps(): void
    {
        FakeWeb::page('https://elsewhere.fake.test/story');
        FakeWeb::page('https://elsewhere.fake.test/', ['Elsewhere' => 'https://elsewhere.fake.test/rss']);
        FakeAtProtoNetwork::makeUnreachable('gone.fake.test');
        FakeWeb::page('https://www.home.fake.test/', ['Home' => 'https://www.home.fake.test/atom.xml']);
        $this->readInTheCategory([
            self::entry('story', 'https://elsewhere.fake.test/story'),
            self::entry('gone', 'https://gone.fake.test/a'),
            self::entry('home', 'https://www.home.fake.test/missing-page'),
        ]);

        static::assertSame(
            [
                'gone' => [],
                'home' => [['url' => 'https://www.home.fake.test/atom.xml', 'title' => 'Home']],
                'story' => [['url' => 'https://elsewhere.fake.test/rss', 'title' => 'Elsewhere']],
            ],
            $this->announced(),
        );
        static::assertSame(
            [['url' => 'https://elsewhere.fake.test/rss', 'title' => 'Elsewhere']],
            self::service(SiteIcons::class)->feedsOf('https://elsewhere.fake.test'),
        );
    }

    public function testTheTargetOfARelayIsThePageAndTheArticlesThatStayOnTheSiteOfTheFeedAreNotSearched(): void
    {
        FakeWeb::page('https://elsewhere.fake.test/story', ['Story' => 'https://elsewhere.fake.test/feed.xml']);
        $this->readInTheCategory([
            [
                'guid' => 'relay',
                'title' => 'relay',
                'link' => 'https://blog.fake.test/relay',
                'description' => '<a href="https://elsewhere.fake.test/story">story</a>',
                'pubDate' => 'Wed, 25 Nov 2026 11:00:00 +0000',
            ],
            self::entry('own', 'https://blog.fake.test/own'),
        ]);

        static::assertSame(
            ['own' => null, 'relay' => [['url' => 'https://elsewhere.fake.test/feed.xml', 'title' => 'Story']]],
            $this->announced(),
        );
    }

    public function testAFeedIsSearchedOnceAnAccountPutsItInTheCategoryForTheArticlesItReceivedBefore(): void
    {
        FakeWeb::page('https://elsewhere.fake.test/story', ['Story' => 'https://elsewhere.fake.test/feed.xml']);
        $story = self::entry('story', 'https://elsewhere.fake.test/story');
        FakeWeb::feed(self::FEED, title: 'Links', items: [$story]);
        $this->refresh();

        static::assertSame(['story' => null], $this->announced());

        $this->clock->sleep(3601);
        $this->readInTheCategory([$story]);

        static::assertSame(
            ['story' => [['url' => 'https://elsewhere.fake.test/feed.xml', 'title' => 'Story']]],
            $this->announced(),
        );
    }

    public function testAnEntryThatLeadsToAnotherPageIsSearchedAgain(): void
    {
        FakeWeb::page('https://elsewhere.fake.test/story', ['Story' => 'https://elsewhere.fake.test/feed.xml']);
        FakeWeb::page('https://other.fake.test/story', ['Other' => 'https://other.fake.test/feed.xml']);
        $this->readInTheCategory([self::entry('story', 'https://elsewhere.fake.test/story')]);

        FakeWeb::feed(self::FEED, title: 'Links', items: [self::entry('story', 'https://other.fake.test/story')]);
        $this->clock->sleep(3601);
        $this->refresh();

        static::assertSame(
            ['story' => [['url' => 'https://other.fake.test/feed.xml', 'title' => 'Other']]],
            $this->announced(),
        );
    }

    public function testATargetThatTheNextRuleOrANewSiteOfTheFeedChangesIsSearchedAgain(): void
    {
        FakeWeb::page('https://elsewhere.fake.test/story', ['Story' => 'https://elsewhere.fake.test/feed.xml']);
        FakeWeb::page('https://blog.fake.test/relay', ['Blog' => 'https://blog.fake.test/feed.xml']);
        $this->readInTheCategory([
            [
                'guid' => 'relay',
                'title' => 'relay',
                'link' => 'https://blog.fake.test/relay',
                'description' => '<a href="https://elsewhere.fake.test/story">story</a>',
                'pubDate' => 'Wed, 25 Nov 2026 11:00:00 +0000',
            ],
        ]);
        static::assertSame(
            [['url' => 'https://elsewhere.fake.test/feed.xml', 'title' => 'Story']],
            $this->announced()['relay'],
        );

        // The entry left the document: only the targets computed again from the file of the feed change its page.
        FakeWeb::feed(self::FEED, title: 'Links', items: [], site: 'https://elsewhere.fake.test/');
        $this->clock->sleep(3601);
        $this->refresh();

        static::assertSame(
            [['url' => 'https://blog.fake.test/feed.xml', 'title' => 'Blog']],
            $this->announced()['relay'],
        );
    }

    public function testTheArticlesOfMoreThanThirtyDaysAreNotSearched(): void
    {
        FakeWeb::page('https://elsewhere.fake.test/old', ['Old' => 'https://elsewhere.fake.test/feed.xml']);
        $this->readInTheCategory([
            self::entry('recent', 'https://elsewhere.fake.test/recent', 'Tue, 27 Oct 2026 12:00:00 +0000'),
            self::entry('old', 'https://elsewhere.fake.test/old', 'Mon, 26 Oct 2026 11:00:00 +0000'),
        ]);

        static::assertSame(['old' => null, 'recent' => []], $this->announced());
    }

    public function testAnotherCopyOfAPageTakesItsResultWithoutReadingThePage(): void
    {
        FakeWeb::page('https://elsewhere.fake.test/story', ['Story' => 'https://elsewhere.fake.test/feed.xml']);
        $this->readInTheCategory([self::entry('first', 'https://elsewhere.fake.test/story')]);

        FakeWeb::page('https://elsewhere.fake.test/story', ['Changed' => 'https://elsewhere.fake.test/changed.xml']);
        FakeWeb::feed(self::FEED, title: 'Links', items: [
            self::entry('first', 'https://elsewhere.fake.test/story'),
            self::entry('again', 'https://elsewhere.fake.test/story?utm_source=links'),
        ]);
        $this->clock->sleep(3601);
        $this->refresh();

        $story = [['url' => 'https://elsewhere.fake.test/feed.xml', 'title' => 'Story']];
        static::assertSame(['again' => $story, 'first' => $story], $this->announced());
    }

    public function testTheSearchGoesOnByBatchesUntilNoArticleWaits(): void
    {
        FakeWeb::page('https://elsewhere.fake.test/', ['Elsewhere' => 'https://elsewhere.fake.test/rss']);
        $entries = [];
        foreach (range(1, SearchAnnouncedFeedsHandler::BATCH + 5) as $number) {
            $entries[] = self::entry("story-{$number}", "https://elsewhere.fake.test/story-{$number}");
        }

        $this->readInTheCategory($entries);

        static::assertNotContains(null, $this->announced());
        static::assertCount(SearchAnnouncedFeedsHandler::BATCH + 5, $this->announced());
    }
}
