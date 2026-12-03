<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Feed\FeedEntry;
use App\Feed\Refresh\EntryRow;
use App\Mercure\AccountListening;
use App\Repository\AccountRepository;
use App\Repository\ArticleRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeHub;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\AddsArticles;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class RefreshFeedHandlerTest extends KernelTestCase
{
    use AddsArticles;
    use RefreshesTheFeed;

    public function testAReadingKeepsTheArticlesOfTheFeedAndItsState(): void
    {
        FakeWeb::feed(
            self::FEED,
            title: 'The Blog',
            items: [
                [
                    'guid' => 'b',
                    'title' => 'Second',
                    'link' => 'https://blog.fake.test/b',
                    'pubDate' => 'Wed, 25 Nov 2026 09:00:00 GMT',
                    'author' => 'ada@blog.fake.test (Ada)',
                    'description' => '<p>Two words</p>',
                ],
                ['guid' => 'a', 'title' => 'First', 'pubDate' => 'Tue, 24 Nov 2026 09:00:00 GMT'],
            ],
            headers: ['etag' => '"v1"'],
        );

        $this->refresh();

        $articles = $this->articles();
        static::assertSame(['Second', 'First'], array_column($articles, 'title'));
        static::assertSame('2026-11-25 09:00:00', $articles[0]['published_at']);
        static::assertSame('https://blog.fake.test/b', $articles[0]['url']);
        static::assertSame('ada@blog.fake.test (Ada)', $articles[0]['author']);
        static::assertSame(1, $articles[0]['reading_minutes']);
        static::assertNull($articles[1]['reading_minutes']);
        static::assertSame('<p>Two words</p>', self::contentOf($articles[0]));

        $feed = $this->feed();
        static::assertSame('The Blog', $feed['title']);
        static::assertSame('https://blog.fake.test/', $feed['site_url']);
        static::assertSame('"v1"', $feed['etag']);
        static::assertSame('2026-11-25 12:00:00', $feed['last_succeeded_at']);
        static::assertSame('2026-11-25 13:00:00', $feed['next_fetch_at']);
        static::assertNull($feed['failure']);
        static::assertSame(2, $feed['entry_count']);
    }

    /**
     * A subscription that comes between the articles of a reading and the save of the feed finds the count of its
     * entries, so that the feed brings its most recent articles unread.
     */
    public function testTheArticlesOfAReadingAndItsCountOfEntriesAreWrittenTogether(): void
    {
        $feedId = (int) $this->connection->fetchOne('SELECT feed_id FROM feed');
        $now = $this->clock->now();
        $rows = array_map(
            static fn(string $guid): EntryRow => new EntryRow(
                Uuid::v7(),
                new FeedEntry(hash('sha256', $guid, binary: true), null, $guid, null, null, null),
                $now,
            ),
            ['a', 'b', 'c'],
        );

        self::service(ArticleRepository::class)
            ->record($feedId, $rows, array_map(static fn(EntryRow $row): Uuid => $row->id, $rows));

        static::assertSame(3, $this->connection->fetchOne('SELECT entry_count FROM feed'));
    }

    public function testANewArticleBecomesUnreadForTheAccountsThatFollowTheFeedAndOnePublishedAgainKeepsItsState(): void
    {
        foreach ([
            FakeAtProtoNetwork::ALICE => FakeAtProtoNetwork::ALICE_DID,
            FakeAtProtoNetwork::BOB => FakeAtProtoNetwork::BOB_DID,
        ] as $handle => $did) {
            self::service(AccountRepository::class)->recordLogin(Did::fromString($did), Handle::fromString($handle));
            self::followInTheIndex($did, [self::FEED => null]);
        }

        FakeWeb::feed(self::FEED, title: 'Blog', items: [['guid' => 'a', 'title' => 'A']]);
        $this->refresh();
        // Bob reads A.
        $this->connection->executeStatement('DELETE FROM unread_article WHERE account_id = (SELECT account_id FROM account WHERE did = ?)', [
            FakeAtProtoNetwork::BOB_DID,
        ]);

        FakeWeb::feed(self::FEED, title: 'Blog', items: [
            ['guid' => 'b', 'title' => 'B'],
            ['guid' => 'a', 'title' => 'A'],
        ]);
        $this->clock->sleep(3601);
        $this->refresh();

        static::assertSame(
            [
                [FakeAtProtoNetwork::ALICE_DID, 'A'],
                [FakeAtProtoNetwork::ALICE_DID, 'B'],
                [FakeAtProtoNetwork::BOB_DID,   'B'],
            ],
            $this->connection->fetchAllNumeric(<<<'SQL'
                SELECT account.did, article.title FROM unread_article
                JOIN account ON account.account_id = unread_article.account_id
                JOIN article ON article.article_id = unread_article.article_id
                ORDER BY account.did, article.title
                SQL),
        );
    }

    public function testAnArticleThatTheFeedPublishesAgainIsKeptOnceAndKeepsItsPlace(): void
    {
        FakeWeb::feed(self::FEED, title: 'Blog', items: [
            ['guid' => 'a', 'title' => 'Draft', 'pubDate' => 'Tue, 24 Nov 2026 09:00:00 GMT', 'description' => 'Old'],
        ]);
        $this->refresh();
        $before = $this->articles()[0];

        FakeWeb::feed(self::FEED, title: 'Blog', items: [
            ['guid' => 'a', 'title' => 'Final', 'pubDate' => 'Wed, 25 Nov 2026 11:00:00 GMT', 'description' => 'New'],
        ]);
        $this->clock->sleep(3601);
        $this->refresh();

        $articles = $this->articles();
        static::assertCount(1, $articles);
        static::assertSame($before['article_id'], $articles[0]['article_id']);
        static::assertSame('Final', $articles[0]['title']);
        static::assertSame('2026-11-24 09:00:00', $articles[0]['published_at']);
        static::assertSame('New', self::contentOf($articles[0]));
    }

    public function testAnArticleWithoutDateOrDatedInTheFutureIsDatedWhenRssBaseFirstSawIt(): void
    {
        FakeWeb::feed(self::FEED, title: 'Blog', items: [
            ['guid' => 'future', 'title' => 'Future', 'pubDate' => 'Fri, 25 Dec 2026 09:00:00 GMT'],
            ['guid' => 'none', 'title' => 'Undated'],
        ]);

        $this->refresh();

        foreach ($this->articles() as $article) {
            static::assertSame($article['first_seen_at'], $article['published_at']);
        }
    }

    public function testAnArticleWithoutTitleShowsTheFirstWordsOfItsText(): void
    {
        FakeWeb::feed(self::FEED, title: 'Blog', items: [
            ['guid' => 'toot', 'description' => '<p>Just a short note</p>'],
        ]);

        $this->refresh();

        static::assertSame('Just a short note', $this->articles()[0]['title']);
    }

    public function testAReaderWhoWaitsIsToldOnTheTopicOfItsAccount(): void
    {
        FakeWeb::feed(self::FEED, title: 'Blog', items: []);
        $did = Did::fromString(FakeAtProtoNetwork::ALICE_DID);

        $this->refresh($did);

        static::assertSame(
            [[AccountListening::topicOf($did)]],
            array_map(static fn($update): array => $update->getTopics(), FakeHub::updates()),
        );
    }

    public function testAReadingFindsTheIconOfTheSiteThenTheRootIconOfASiteWithout(): void
    {
        FakeWeb::feed(self::FEED, title: 'Blog', items: [], site: 'https://blog.fake.test/home');
        FakeAtProtoNetwork::publish(
            'https://blog.fake.test/home',
            body: '<!doctype html><link rel="stylesheet" href="/s.css"><link rel="shortcut icon" href="/i/icon.png">',
            contentType: 'text/html',
        );
        $this->refresh();
        static::assertSame('https://blog.fake.test/i/icon.png', $this->feed()['icon_url']);

        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $this->connection->executeStatement("UPDATE feed SET icon_checked_at = '2026-11-01 00:00:00'");
        // The worker clears its entity manager after each message.
        self::service(EntityManagerInterface::class)->clear();
        FakeAtProtoNetwork::reset();
        FakeWeb::feed(
            self::FEED,
            title: 'Blog',
            items: [['guid' => 'a', 'title' => 'A']],
            site: 'https://blog.fake.test/',
        );
        $this->clock->sleep(3601);
        $this->refresh();

        static::assertSame('https://blog.fake.test/favicon.ico', $this->feed()['icon_url']);
    }
}
