<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Article\Shelf;
use App\Feed\Refresh\RefreshFeeds;
use App\Feed\Refresh\RefreshFeedsHandler;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * An article that reaches the reader through several feeds shows once: on the line of the blog that publishes it, with
 * "+N sources", and its page names the others.
 */
final class DuplicatesTest extends WebTestCase
{
    use GetsServices;
    use InteractsWithLiveComponents;
    use SignsInToRead;

    private const string CHANNEL = 'https://channel.fake.test/rss';

    /**
     * A post, and an article titled as one of the news site.
     */
    private const array POSTS = [
        [
            'guid' => 'post',
            'title' => 'A post',
            'link' => 'https://blog.fake.test/post?utm_source=rss',
            'pubDate' => 'Tue, 24 Nov 2026 09:00:00 GMT',
        ],
        [
            'guid' => 'same',
            'title' => 'Same title',
            'link' => 'https://blog.fake.test/same',
            'pubDate' => 'Mon, 23 Nov 2026 09:00:00 GMT',
        ],
    ];

    public function testThePostOfTheBlogShowsOnceUnderItsNameWithItsOtherSourcesAndAnotherArticleOfTheSameTitleApart(): void
    {
        $this->followAll(['Aggregator']);
        self::publish();

        $this->signInAndFollow();

        static::assertSame(
            [
                ['A post',     'Blog', '+3 sources'],
                ['Same title', 'News', ''],
                ['Same title', 'Blog', ''],
            ],
            self::lines($this->client->getCrawler()),
        );
        static::assertSame(
            [['A post', 'Blog', '+3 sources']],
            self::lines($this->client->request('GET', '/categories/aggregator')),
        );
        static::assertSame(
            '1',
            $this->client->getCrawler()->filter('[data-test="category-unread"] [aria-hidden]')->first()->text(),
        );
        // The page of a feed speaks of its entries only.
        static::assertSame(
            [
                ['Another message', 'Channel', ''],
                ['A message',       'Channel', ''],
            ],
            self::lines($this->client->request('GET', '/feeds/' . self::feedAddress(self::CHANNEL)->recordKey())),
        );

        $page = $this->client->request('GET', '/articles/' . self::idOf('A message'));

        static::assertSame('Other sources', $page->filter('#article-sources-title')->text());
        static::assertSame(
            [
                ['Blog',    null],
                ['News',    null],
                ['Channel', 'https://channel.fake.test/6'],
            ],
            $page->filter('[data-test="article-source"]')->each(static fn(Crawler $source): array => [
                $source->filter('[data-test="article-source-feed"]')->text(),
                $source->filter('[data-test="article-source-entry"]')->count() > 0
                    ? $source->filter('[data-test="article-source-entry"]')->attr('href')
                    : null,
            ]),
        );
        static::assertSame('View on channel.fake.test ↗', $page->filter('[data-test="article-source-entry"]')->text());
    }

    public function testOpeningTheLineReadsEveryCopyAndMarkingItUnreadBringsThemAllBack(): void
    {
        $this->followAll([]);
        self::publish();
        $this->signInAndFollow();
        static::assertSame(
            '5',
            $this->client->getCrawler()->filter('[data-test="unread-count"] [aria-hidden]')->text(),
        );

        $this->client->request('GET', '/articles/' . self::idOf('A post'));

        static::assertSame(
            '4',
            $this->client->getCrawler()->filter('[data-test="unread-count"] [aria-hidden]')->text(),
        );
        static::assertSame(['read'], $this->states(self::BLOG, 'A post'));
        static::assertSame(['read'], $this->states(self::NEWS, 'A post on hn'));
        static::assertSame(
            ['1', '1', '2'],
            $this->client
                ->request('GET', '/subscriptions')
                ->filter('[data-test="feed-unread"] [aria-hidden]')
                ->each(static fn(Crawler $count): string => $count->text()),
        );

        $this->createLiveComponent('MarkUnread', ['article' => self::idOf('A post on hn')], $this->client)->call(
            'markUnread',
        );

        static::assertSame(['unread'], $this->states(self::BLOG, 'A post'));
        static::assertSame(['unread'], $this->states(self::NEWS, 'A post on hn'));
    }

    public function testAChannelTakenOutOfAggregatorShowsItsMessagesApartReadAsTheirArticleWas(): void
    {
        $this->followAll(['aggregator']);
        self::publish();
        $this->signInAndFollow();
        $this->client->request('GET', '/articles/' . self::idOf('A post'));

        $this->followAll([]);
        $this->client->request('GET', '/feeds');

        static::assertSame(
            [
                ['Same title', 'News', ''],
                ['Same title', 'Blog', ''],
            ],
            self::lines($this->client->getCrawler()),
        );
        static::assertSame(['read', 'read'], $this->states(self::CHANNEL));
    }

    public function testTheStarOfARelayStaysWhenTheOriginalArrivesWhoseLineTakesItsPlace(): void
    {
        $this->followAll([]);
        self::publish(posts: []);
        $this->signInAndFollow();
        $this->createLiveComponent('ArticleList', [], $this->client)->call('shelve', [
            'id' => self::idOf('A post on hn'),
            'shelf' => 'favorites',
        ]);

        self::publish();
        // The next reading of the blog, an hour later.
        self::service(Connection::class)
            ->executeStatement("UPDATE feed SET last_fetched_at = datetime(last_fetched_at, '-1 hour')");
        self::service(RefreshFeedsHandler::class)(new RefreshFeeds([self::feedAddress(self::BLOG)->recordKey()]));

        $favorites = $this->client->request('GET', '/favorites');
        static::assertSame([['A post', 'Blog', '+1 source']], self::lines($favorites));
        static::assertSame('true', $favorites->filter('[data-test="favorites"]')->attr('aria-pressed'));

        $this->createLiveComponent('ArticleList', ['shelf' => Shelf::Favorites], $this->client)->call('unshelve', [
            'id' => self::idOf('A post'),
            'shelf' => 'favorites',
        ]);

        static::assertSame([], self::lines($this->client->request('GET', '/favorites')));
    }

    /**
     * Alice follows the blog, the news site, whose entries lead to the posts of the blog, and the channel, whose
     * messages relay them, with these categories.
     *
     * @param list<string> $categories
     */
    private function followAll(array $categories): void
    {
        self::follow(self::BLOG, title: null);
        self::follow(self::NEWS, title: null);
        FakeRepository::put(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            self::feedAddress(self::CHANNEL)->recordKey(),
            ['feedUrl' => self::CHANNEL, 'tags' => $categories, 'createdAt' => '2026-11-24T10:00:00.000Z'],
        );
    }

    /**
     * The blog publishes a post and an article titled as one of the news site. The news site links to the post, and
     * the channel relays it twice.
     *
     * @param list<array<string, string>> $posts the entries of the blog
     */
    private static function publish(array $posts = self::POSTS): void
    {
        FakeWeb::feed(self::BLOG, title: 'Blog', items: $posts);
        FakeWeb::feed(self::NEWS, title: 'News', site: 'https://news.fake.test/', items: [
            [
                'guid' => 'hn',
                'title' => 'A post on hn',
                'link' => 'http://blog.fake.test/post',
                'pubDate' => 'Wed, 25 Nov 2026 09:00:00 GMT',
            ],
            [
                'guid' => 'other',
                'title' => 'Same title',
                'link' => 'https://news.fake.test/other',
                'pubDate' => 'Mon, 23 Nov 2026 10:00:00 GMT',
            ],
        ]);
        FakeWeb::feed(self::CHANNEL, title: 'Channel', site: 'https://channel.fake.test/', items: [
            [
                'guid' => '6',
                'title' => 'Another message',
                'link' => 'https://channel.fake.test/6',
                'pubDate' => 'Wed, 25 Nov 2026 11:00:00 GMT',
                'description' => '<p>Again <a href="https://blog.fake.test/post">the post</a></p>',
            ],
            [
                'guid' => '5',
                'title' => 'A message',
                'link' => 'https://channel.fake.test/5',
                'pubDate' => 'Wed, 25 Nov 2026 10:00:00 GMT',
                'description' => '<p>Read <a href="https://blog.fake.test/post/">the post</a></p>',
            ],
        ]);
    }

    /**
     * @return list<array{string, string, string}> the title, the feed and the other sources of each line
     */
    private static function lines(Crawler $page): array
    {
        return $page->filter('[data-test="article"]')->each(static fn(Crawler $line): array => [
            $line->filter('[data-test="article-title"]')->text(),
            $line->filter('[data-test="article-feed"]')->text(),
            $line->filter('[data-test="article-sources"]')->count() > 0
                ? $line->filter('[data-test="article-sources"]')->text()
                : '',
        ]);
    }

    /**
     * @return list<string> the state of the lines of the page of the feed, of this title or all
     */
    private function states(string $feed, ?string $title = null): array
    {
        $page = $this->client->request('GET', '/feeds/' . self::feedAddress($feed)->recordKey());

        return array_values(array_filter($page->filter('[data-test="article"]')->each(
            static fn(Crawler $line): ?string => null === $title
                || $line->filter('[data-test="article-title"]')->text() === $title
                    ? $line->attr('data-state')
                    : null,
        )));
    }

    private static function idOf(string $title): string
    {
        $id = self::service(Connection::class)->fetchOne('SELECT article_id FROM article WHERE title = ?', [$title]);

        return Uuid::fromBinary(\is_string($id) ? $id : throw new \LogicException("No article {$title}."))->toRfc4122();
    }
}
