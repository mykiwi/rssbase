<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Article\Shelf;
use App\AtProto\Identity\Did;
use App\Repository\AccountArticleRepository;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * A reader who puts a feed in the category "aggregator" reads the articles that its entries relay: the lines name
 * their sites, "Original" opens them, and the page of an article keeps the entry.
 */
final class AggregatorTest extends WebTestCase
{
    use GetsServices;
    use InteractsWithLiveComponents;
    use SignsInToRead;

    /**
     * The Telegram channel "Important Dev News", as tg.i-c-a.su publishes it.
     */
    private const string CHANNEL = 'https://tg.fake.test/rss/important_stories_alert_hacknews';

    private const string POST = 'https://t.me/important_stories_alert_hacknews/';

    private const array RELAYED = [
        'blog.cloudflare.com/1111-withdrawal-from-belgium/',
        'hyperknot.com/blog/github-sponsors-fee-bug/',
        '/important_stories_alert_hacknews/5757',
        'news.fake.test/story',
        'elsewhere.fake.test/noted',
    ];

    /**
     * The lines without the category: the post without address has no path.
     */
    private const array ENTRIES = [
        '/important_stories_alert_hacknews/5759',
        '/important_stories_alert_hacknews/5758',
        '/important_stories_alert_hacknews/5757',
        'news.fake.test/story',
    ];

    public function testTheLinesOfTheCategoryNameTheSitesOfTheRelayedArticlesWhereverTheyShow(): void
    {
        $this->followTheChannel(['Aggregator']);

        $this->signInAndFollow();
        $articles = $this->client->getCrawler();
        static::assertSame(self::RELAYED, self::paths($articles));
        static::assertSame(
            [
                'https://blog.cloudflare.com/1111-withdrawal-from-belgium/',
                'https://hyperknot.com/blog/github-sponsors-fee-bug/',
                self::POST . '5757',
                'https://news.fake.test/story',
                'https://elsewhere.fake.test/noted',
            ],
            $articles
                ->filter('[data-test="article-original"]')
                ->each(static fn(Crawler $link): ?string => $link->attr('href')),
        );
        static::assertSame(self::RELAYED, self::paths($this->client->request('GET', '/categories/aggregator')));
        static::assertSame(self::RELAYED, self::paths($this->client->request('GET', '/feeds/' . self::channelKey())));

        $ids = self::ids($articles);
        self::service(AccountArticleRepository::class)
            ->shelve(Did::fromString(FakeAtProtoNetwork::ALICE_DID), [$ids[1]], Shelf::Later, new \DateTimeImmutable());
        static::assertSame([self::RELAYED[1]], self::paths($this->client->request('GET', '/later')));
        $this->client->request('GET', "/articles/{$ids[0]->toRfc4122()}");
        static::assertSame([self::RELAYED[0]], self::paths($this->client->request('GET', '/history')));
    }

    public function testOriginalOpensTheRelayedArticleAndThePageKeepsTheEntryWhoseArticleIsTheFullOne(): void
    {
        $this->followTheChannel(['aggregator']);
        $this->signInAndFollow();
        [$cloudflare, , $own, , $note] = self::ids($this->client->getCrawler());

        $this->client->followRedirects(false);
        $this->client->request('GET', "/articles/{$cloudflare->toRfc4122()}/original");
        self::assertResponseRedirects('https://blog.cloudflare.com/1111-withdrawal-from-belgium/');
        $this->client->followRedirects();
        static::assertSame([self::RELAYED[0]], self::paths($this->client->request('GET', '/history')));

        $page = $this->client->request('GET', "/articles/{$cloudflare->toRfc4122()}");
        static::assertSame('View on t.me ↗', $page->filter('[data-test="article-entry"]')->text());
        static::assertSame(self::POST . '5759', $page->filter('[data-test="article-entry"]')->attr('href'));
        static::assertCount(1, $page->filter('[data-test="article-original"]'));
        // The reading already read the page of the relayed article, for the feeds that it announces.
        $before = \count(FakeAtProtoNetwork::requests());
        $this->createLiveComponent('ArticleReader', ['article' => $cloudflare->toRfc4122()], $this->client)->call(
            'fetchFull',
        );
        $requests = \array_slice(FakeAtProtoNetwork::requests(), $before);
        static::assertContains('GET ' . self::POST . '5759', $requests);
        static::assertNotContains('GET https://blog.cloudflare.com/1111-withdrawal-from-belgium/', $requests);

        static::assertCount(
            0,
            $this->client->request('GET', "/articles/{$own->toRfc4122()}")->filter('[data-test="article-entry"]'),
        );
        // The post without address relays an article, without a page of its own to view.
        $page = $this->client->request('GET', "/articles/{$note->toRfc4122()}");
        static::assertCount(1, $page->filter('[data-test="article-original"]'));
        static::assertCount(0, $page->filter('[data-test="article-entry"]'));
    }

    /**
     * @param list<string> $categories
     * @param list<string> $paths
     */
    #[TestWith([['AGGREGATOR', 'News'], self::RELAYED])]
    #[TestWith([['aggregators'], self::ENTRIES])]
    #[TestWith([['Agrégateurs'], self::ENTRIES])]
    #[TestWith([[], self::ENTRIES])]
    public function testOnlyTheCategoryAggregatorInAnyCaseRelays(array $categories, array $paths): void
    {
        $this->followTheChannel($categories);

        $this->signInAndFollow();

        static::assertSame($paths, self::paths($this->client->getCrawler()));
    }

    public function testAPrivateSubscriptionInTheCategoryRelaysToo(): void
    {
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::channelKey(), [
            'feedUrl' => self::CHANNEL,
            'tags' => ['aggregator'],
            'createdAt' => '2026-11-24T10:00:00.000Z',
        ]);
        self::publishTheChannel();

        $this->signInAndFollow();

        static::assertSame(self::RELAYED, self::paths($this->client->getCrawler()));
    }

    public function testAnotherAccountWithoutTheCategoryAndTheReaderWhoLeavesItSeeTheAddressesOfTheEntries(): void
    {
        $this->followTheChannel(['aggregator']);
        $this->signInAndFollow();
        static::assertSame(self::RELAYED, self::paths($this->client->getCrawler()));

        $this->followTheChannel(['Links']);
        static::assertSame(self::ENTRIES, self::paths($this->client->request('GET', '/feeds')));

        FakeRepository::put(FakeAtProtoNetwork::BOB_DID, Subscription::COLLECTION, self::channelKey(), [
            'feedUrl' => self::CHANNEL,
            'createdAt' => '2026-11-24T10:00:00.000Z',
        ]);
        $this->followTheChannel(['aggregator']);
        $this->client->getCookieJar()->clear();
        $this->client->followRedirects(false);
        self::answer(
            $this->client,
            self::submitHandle($this->client, FakeAtProtoNetwork::BOB),
            FakeAtProtoNetwork::BOB_DID,
        );

        static::assertSame(self::ENTRIES, self::paths($this->client->request('GET', '/feeds')));
    }

    /**
     * @param list<string>                $categories
     * @param ?list<array<string, string>> $items      the entries of the channel, else five of its entries
     */
    private function followTheChannel(array $categories, ?array $items = null): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::channelKey(), [
            'feedUrl' => self::CHANNEL,
            'tags' => $categories,
            'createdAt' => '2026-11-24T10:00:00.000Z',
        ]);
        self::publishTheChannel($items);
    }

    /**
     * @param ?list<array<string, string>> $items
     */
    private static function publishTheChannel(?array $items = null): void
    {
        FakeWeb::feed(
            self::CHANNEL,
            title: 'Important Dev News',
            items: $items ?? [
                [
                    'guid' => self::POST . '5759',
                    'title' => "[Media] Cloudflare's forced withdrawal of 1.1.1.1 from Belgium:",
                    'link' => self::POST . '5759',
                    'pubDate' => 'Thu, 10 Dec 2026 18:16:43 +0300',
                    'description' => <<<'HTML'
                        <br/>Cloudflare&apos;s forced withdrawal of <a href="1.1.1.1">1.1.1.1</a> from Belgium:<br><a href="https://blog.cloudflare.com/1111-withdrawal-from-belgium/">https://blog.cloudflare.com/1111-withdrawal-from-belgium/</a><br/><br/><blockquote cite="https://blog.cloudflare.com/1111-withdrawal-from-belgium"><cite><b>Cloudflare Blog</b></cite></br><b>Cloudflare’s forced withdrawal of 1.1.1.1 from Belgium</b></br>On January 2, 2027, as a result of a recent court order, Cloudflare will stop offering its public DNS resolver 1.1.1.1 to users in Belgium.</br></blockquote>
                        HTML,
                ],
                [
                    'guid' => self::POST . '5758',
                    'title' => '[Media] GitHub Sponsors took a $1k fee on a $1k donation:',
                    'link' => self::POST . '5758',
                    'pubDate' => 'Thu, 10 Dec 2026 16:46:40 +0300',
                    'description' => <<<'HTML'
                        <br/>GitHub Sponsors took a $1k fee on a $1k donation:<br><a href="https://hyperknot.com/blog/github-sponsors-fee-bug/">https://hyperknot.com/blog/github-sponsors-fee-bug/</a><br/><br/><blockquote cite="https://hyperknot.com/blog/github-sponsors-fee-bug"><cite><b>hyperknot</b></cite></br><b>GitHub Sponsors took a $1,000 fee on a $1,000 donation</b></br></blockquote>
                        HTML,
                ],
                [
                    'guid' => self::POST . '5757',
                    'title' => 'The channel is on Mastodon too',
                    'link' => self::POST . '5757',
                    'pubDate' => 'Thu, 10 Dec 2026 15:00:00 +0300',
                    'description' => '<p>Follow <a href="https://t.me/important_stories_alert_hacknews">it</a>.</p>',
                ],
                [
                    'guid' => 'story',
                    'title' => 'A story elsewhere',
                    'link' => 'https://news.fake.test/story',
                    'pubDate' => 'Thu, 10 Dec 2026 14:00:00 +0300',
                    'description' => '<a href="https://elsewhere.fake.test/cited">cited</a>',
                ],
                [
                    'guid' => 'note',
                    'title' => 'A post without address',
                    'pubDate' => 'Thu, 10 Dec 2026 13:00:00 +0300',
                    'description' => '<a href="/about">about</a> <a href="https://elsewhere.fake.test/noted">noted</a>',
                ],
            ],
            site: 'https://t.me/s/important_stories_alert_hacknews',
        );
    }

    private static function channelKey(): string
    {
        return self::feedAddress(self::CHANNEL)->recordKey();
    }

    /**
     * @return list<string> what the line of each article shows of its address
     */
    private static function paths(Crawler $page): array
    {
        return $page->filter('[data-test="article-path"]')->each(static fn(Crawler $path): string => $path->text());
    }

    /**
     * @return list<Uuid> the article of each line
     */
    private static function ids(Crawler $page): array
    {
        return $page->filter(
            '[data-test="article-title"]',
        )->each(static fn(Crawler $title): Uuid => Uuid::fromString((string) preg_replace(
            '~^/articles/([^?]+).*$~',
            replacement: '$1',
            subject: (string) $title->attr('href'),
        )));
    }
}
