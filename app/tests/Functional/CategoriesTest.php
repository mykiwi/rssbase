<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\GetsServices;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The categories of the feeds: their bar on "Articles", the list of each, and the filter of "Subscriptions".
 */
final class CategoriesTest extends WebTestCase
{
    use GetsServices;
    use InteractsWithLiveComponents;
    use SignsInToRead;

    private const string OTHER = 'https://other.fake.test/feed.xml';

    public function testTheBarListsTheCategoriesByTheirUnreadArticlesThenByName(): void
    {
        [$blog] = $this->followAndRead();

        $page = $this->client->request('GET', '/feeds');

        static::assertSame(
            [
                ['/categories/Sport', '5'],
                ['/categories/News',  '2'],
            ],
            self::categories($page),
        );
        static::assertSame('page', $page->filter('[data-test="category-all"]')->attr('aria-current'));

        foreach ($blog as $article) {
            $this->client->request('GET', "/articles/{$article->toRfc4122()}");
        }

        static::assertSame(
            [
                ['/categories/News',  '2'],
                ['/categories/Sport', '2'],
            ],
            self::categories($this->client->request('GET', '/feeds')),
        );
    }

    public function testTheListOfACategoryShowsTheUnreadArticlesOfItsFeedsOnly(): void
    {
        $this->followAndRead();

        $sport = $this->client->request('GET', '/categories/sport');

        static::assertSame('Sport', $sport->filter('h1')->text());
        static::assertSame(['News 1', 'News 0', 'Blog 2', 'Blog 1', 'Blog 0'], self::titles($sport));
        static::assertSame('page', $sport->filter('[data-test="category-pill"]')->first()->attr('aria-current'));
        static::assertSame(['News 1', 'News 0'], self::titles($this->client->request('GET', '/categories/NEWS')));
        $this->client->request('GET', '/categories/unknown');
        static::assertResponseStatusCodeSame(404);
    }

    public function testAnArticleReadInOneCategoryIsReadInTheOtherAndItsNeighborsStayInItsList(): void
    {
        [, $news] = $this->followAndRead();

        $article = $this->client->request('GET', "/articles/{$news[1]->toRfc4122()}?from=category:sport");

        static::assertSame('/categories/Sport', $article->filter('[data-test="back-to-list"]')->attr('href'));
        static::assertStringContainsString(
            'from=category:sport',
            (string) $article->filter('[data-test="next"]')->attr('href'),
        );
        static::assertSame(['News 0'], self::titles($this->client->request('GET', '/categories/news')));
    }

    public function testMarkingThePageOfACategoryAndRefreshingItTouchOnlyItsFeeds(): void
    {
        $this->followAndRead();
        $news = $this->createLiveComponent('ArticleList', ['title' => 'News', 'category' => 'news'], $this->client);
        $ids = (string) $news->render()->crawler()->filter('[data-test="mark-page"]')->attr('data-live-ids-param');

        $news->call('markPage', ['ids' => $ids]);
        $news->call('refresh');

        static::assertSame(
            [self::NEWS],
            self::service(Connection::class)
                ->fetchFirstColumn('SELECT url FROM feed WHERE last_fetched_at IS NOT NULL AND url <> ? ORDER BY url', [
                    self::OTHER,
                ]),
        );
        static::assertSame(
            ['Blog 2', 'Blog 1', 'Blog 0'],
            self::titles($this->client->request('GET', '/categories/sport')),
        );
    }

    public function testSubscriptionsKeepTheFeedsOfACategoryOrThoseWithout(): void
    {
        $this->followAndRead();

        $news = $this->client->request('GET', '/subscriptions?category=news');
        $without = $this->client->request('GET', '/subscriptions?uncategorized=1');

        static::assertSame([self::NEWS], self::feeds($news));
        static::assertSame([self::OTHER], self::feeds($without));
        static::assertSame(
            ['News', 'Sport'],
            $without->filter('[data-test="filter-category"]')->each(static fn(Crawler $link): string => $link->text()),
        );
    }

    /**
     * Alice follows the blog in "Sport", the news in "News" and "sport", and another feed without a category, then
     * signs in: the articles that the feeds still publish become unread.
     *
     * @return array{list<Uuid>, list<Uuid>} the articles of the blog, then those of the news
     */
    private function followAndRead(): array
    {
        foreach ([self::BLOG => ['Sport'], self::NEWS => ['News', 'sport'], self::OTHER => []] as $feed => $tags) {
            $address = self::feedAddress($feed);
            FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $address->recordKey(), [
                'feedUrl' => $address->value,
                'tags' => $tags,
                'createdAt' => '2026-11-24T10:00:00.000Z',
            ]);
            FakeAtProtoNetwork::makeUnreachable((string) parse_url($feed, \PHP_URL_HOST));
        }

        $articles = [
            self::addArticles(self::BLOG, count: 3, from: '2026-11-01 00:00:00', prefix: 'Blog'),
            self::addArticles(self::NEWS, count: 2, from: '2026-11-02 00:00:00', prefix: 'News'),
        ];
        $this->signInAndFollow();
        // The readings of the visit end at once in the tests: the next ones start from feeds never read.
        self::service(Connection::class)
            ->executeStatement('UPDATE feed SET requested_at = NULL, last_fetched_at = NULL');

        return $articles;
    }

    /**
     * @return list<string>
     */
    private static function titles(Crawler $page): array
    {
        return $page->filter('[data-test="article-title"]')->each(static fn(Crawler $title): string => $title->text());
    }

    /**
     * @return list<array{string, string}> the address of each category of the bar and its unread articles
     */
    private static function categories(Crawler $page): array
    {
        return $page->filter('[data-test="category-pill"]')->each(static fn(Crawler $pill): array => [
            (string) $pill->attr('href'),
            $pill->filter('[data-test="category-unread"] [aria-hidden]')->text(),
        ]);
    }

    /**
     * @return list<string>
     */
    private static function feeds(Crawler $page): array
    {
        return $page->filter('[data-test="feed"]')->each(static fn(Crawler $feed): string => (string) $feed->attr(
            'data-feed',
        ));
    }
}
