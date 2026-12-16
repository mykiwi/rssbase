<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * Alice follows "Links", whose entries lead to other sites: its story leads to elsewhere.fake.test, whose page
 * announces the feed "Elsewhere". The sites start without their home pages in the cache.
 *
 * @require-extends WebTestCase
 */
trait FollowsAnAggregator
{
    use InteractsWithLiveComponents;
    use SignsInToRead {
        setUp as private signsInToRead;
    }

    private const string LINKS = 'https://links.fake.test/feed.xml';
    private const string STORY = 'https://elsewhere.fake.test/story';
    private const string ELSEWHERE = 'https://elsewhere.fake.test/feed.xml';

    #[\Override]
    protected function setUp(): void
    {
        $this->signsInToRead();
        $cache = self::getContainer()->get('cache.site_icons');
        static::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->clear();
    }

    /**
     * @param list<string>          $categories the categories of "Links"
     * @param array<string, string> $feeds      the feeds that the page of the story announces, by title
     */
    private static function followTheLinks(
        array $categories = ['Aggregator'],
        array $feeds = ['Elsewhere' => self::ELSEWHERE],
    ): void {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::LINKS), [
            'feedUrl' => self::LINKS,
            'tags' => $categories,
            'createdAt' => '2026-11-24T10:00:00.000Z',
        ]);
        self::publishTheLinks($feeds);
    }

    /**
     * "Links", its story and the feeds that the page of the story announces, by title.
     *
     * @param array<string, string> $feeds
     */
    private static function publishTheLinks(array $feeds = ['Elsewhere' => self::ELSEWHERE]): void
    {
        $yesterday = new \DateTimeImmutable('-1 day');
        FakeWeb::feed(
            self::LINKS,
            title: 'Links',
            items: [
                self::entry('A story elsewhere', self::STORY, $yesterday),
                self::entry('A post of Links', 'https://links.fake.test/own', $yesterday->modify('-1 hour')),
            ],
            site: 'https://links.fake.test/',
        );
        FakeWeb::page(self::STORY, $feeds);
        foreach ($feeds as $title => $feed) {
            FakeWeb::rssFeed($feed, $title, site: 'https://elsewhere.fake.test/');
        }
    }

    /**
     * @param ?string $category the folded name of the category of the list, null for "Articles"
     */
    private function articles(?string $category = null): TestLiveComponent
    {
        return $this->createLiveComponent(
            'ArticleList',
            null === $category ? [] : ['category' => $category, 'title' => $category],
            $this->client,
        );
    }

    /**
     * @return list<string> the name of the button "Subscribe" of each line that has one, by the title of the line
     */
    private static function proposals(Crawler $page): array
    {
        return $page
            ->filter('[data-test="article"]')
            ->reduce(static fn(Crawler $line): bool => 1 === $line->filter('[data-test="subscribe"]')->count())
            ->each(static fn(Crawler $line): string => \sprintf(
                '%s: %s',
                $line->filter('[data-test="article-title"]')->text(),
                (string) $line->filter('[data-test="subscribe"]')->attr('aria-label'),
            ));
    }

    /**
     * The article of the story, which the button names.
     */
    private static function story(Crawler $page): string
    {
        return (string) $page->filter('[data-test="subscribe"]')->attr('data-live-id-param');
    }

    /**
     * @return array<string, mixed> the subscriptions of the library of Alice, by key
     */
    private static function library(): array
    {
        return FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);
    }

    private static function key(string $feed): string
    {
        return self::feedAddress($feed)->recordKey();
    }

    /**
     * @return array<string, string>
     */
    private static function entry(string $title, string $link, \DateTimeImmutable $date): array
    {
        return ['guid' => $link, 'title' => $title, 'link' => $link, 'pubDate' => $date->format(\DATE_RSS)];
    }
}
