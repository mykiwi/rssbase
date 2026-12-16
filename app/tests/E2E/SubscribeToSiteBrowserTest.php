<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use Playwright\Symfony\Test\PlaywrightTestCase;
use Psr\Cache\CacheItemPoolInterface;

use function Playwright\Testing\expect;

/**
 * "Subscribe" on the lines of an aggregator: the reader follows the site of a relayed story without leaving the list,
 * and "Undo" brings the buttons back, with the focus on the one that the reader clicked.
 */
final class SubscribeToSiteBrowserTest extends PlaywrightTestCase
{
    use BrowsesMyFeeds {
        setUp as private browsesMyFeeds;
    }

    private const string LINKS = 'https://links.fake.test/feed.xml';
    private const string ELSEWHERE = 'https://elsewhere.fake.test/feed.xml';

    #[\Override]
    protected function setUp(): void
    {
        $this->browsesMyFeeds();
        $cache = self::getContainer()->get('cache.site_icons');
        static::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->clear();
    }

    public function testAReaderFollowsTheSiteOfARelayedStoryThenUndoes(): void
    {
        self::followTheLinks([
            'A story elsewhere' => 'https://elsewhere.fake.test/story',
            'Another story elsewhere' => 'https://elsewhere.fake.test/another',
        ], ['Elsewhere' => self::ELSEWHERE]);
        $page = $this->signIn();
        $buttons = $page->getByRole('button', ['name' => 'Subscribe to elsewhere.fake.test']);
        expect($buttons)->toHaveCount(2);

        $buttons->first()->click();

        expect($page->locator('[data-test="subscribed"]'))->toContainText('Subscribed privately to Elsewhere');
        expect($buttons)->toHaveCount(0);

        $page->getByRole('button', ['name' => 'Undo'])->click();

        expect($buttons)->toHaveCount(2);
        expect($buttons->first())->toBeFocused();
        expect($page->locator('[data-test="subscribed"]'))->toHaveCount(0);
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        self::assertNoBrowserError($page);
    }

    public function testAStoryWhosePageAnnouncesSeveralFeedsLeadsToChooseAFeedThenBackToArticlesWithUndo(): void
    {
        $comments = 'https://elsewhere.fake.test/comments.xml';
        self::followTheLinks(['A story elsewhere' => 'https://elsewhere.fake.test/story'], [
            'Elsewhere' => self::ELSEWHERE,
            'Comments' => $comments,
        ]);
        FakeWeb::rssFeed($comments, title: 'Comments', site: 'https://elsewhere.fake.test/');
        $page = $this->signIn();

        $page->getByRole('button', ['name' => 'Subscribe to elsewhere.fake.test'])->click();

        $page->waitForURL(self::SITE . '/articles/*/subscribe?from=articles');
        $page->getByLabel('Comments')->check();
        $page->getByRole('button', ['name' => 'Follow this feed'])->click();
        $page->waitForURL(self::SITE . '/feeds');
        $button = $page->getByRole('button', ['name' => 'Subscribe to elsewhere.fake.test']);
        expect($page->locator('[data-test="subscribed"]'))->toContainText('Subscribed privately to Comments');
        expect($button)->toHaveCount(0);
        static::assertSame(
            [self::key($comments)],
            array_keys(FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );

        $page->getByRole('button', ['name' => 'Undo'])->click();

        expect($button)->toHaveCount(1);
        expect($button)->toBeFocused();
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        self::assertNoBrowserError($page);
    }

    /**
     * Alice puts "Links" in the category "aggregator": its entries lead to the stories, whose pages announce the feeds.
     *
     * @param array<string, string> $stories the address of each story, by title, the most recent first
     * @param array<string, string> $feeds   the feeds that the page of each story announces, by title
     */
    private static function followTheLinks(array $stories, array $feeds): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::LINKS), [
            'feedUrl' => self::LINKS,
            'tags' => ['Aggregator'],
            'createdAt' => '2026-11-24T10:00:00.000Z',
        ]);
        $date = new \DateTimeImmutable('-1 day');
        $items = [];
        foreach ($stories as $title => $story) {
            FakeWeb::page($story, $feeds);
            $items[] = ['guid' => $story, 'title' => $title, 'link' => $story, 'pubDate' => $date->format(\DATE_RSS)];
            $date = $date->modify('-1 hour');
        }
        FakeWeb::feed(self::LINKS, title: 'Links', items: $items, site: 'https://links.fake.test/');
        FakeWeb::rssFeed(self::ELSEWHERE, title: 'Elsewhere', site: 'https://elsewhere.fake.test/');
    }

    private static function key(string $feed): string
    {
        return (FeedAddress::tryFrom($feed) ?? throw new \LogicException('Not a feed address.'))->recordKey();
    }
}
