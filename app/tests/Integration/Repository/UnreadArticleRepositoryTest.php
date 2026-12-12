<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Repository\AccountRepository;
use App\Tests\GetsServices;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * A feed that enters the index of an account brings the articles that it still publishes unread (rule 3 of the pitch
 * of the story 008), and the read state of a feed stays when the account leaves it.
 */
final class UnreadArticleRepositoryTest extends KernelTestCase
{
    use AddsArticles;
    use GetsServices;
    use ResetsTheReading;

    private const string READER = 'did:plc:unreadreader7abcdefghijk';
    private const string FEED = 'https://blog.fake.test/feed.xml';

    protected function setUp(): void
    {
        self::resetTheReading();
        self::service(AccountRepository::class)
            ->recordLogin(Did::fromString(self::READER), Handle::fromString('reader.fake.test'));
    }

    public function testAFeedThatEntersTheIndexBringsUnreadTheArticlesThatItStillPublishesButNotTheReadOnes(): void
    {
        $articles = self::addArticles(self::FEED, count: 5, from: '2026-11-20 10:00');
        self::lastReadingFound(2);
        self::markRead($articles[4]);

        self::followInTheIndex(self::READER, [self::FEED => null]);

        static::assertSame([$articles[3]->toRfc4122()], self::unread());
    }

    public function testAFeedNeverReadBringsNothingBeforeItsFirstReading(): void
    {
        self::addArticles(self::FEED, count: 2, from: '2026-11-20 10:00');
        self::lastReadingFound(null);

        self::followInTheIndex(self::READER, [self::FEED => null]);

        static::assertSame([], self::unread());
    }

    public function testAFeedAlreadyInTheIndexBringsNothingWhenItsSubscriptionChanges(): void
    {
        $articles = self::addArticles(self::FEED, count: 2, from: '2026-11-20 10:00');
        self::lastReadingFound(2);
        self::followInTheIndex(self::READER, [self::FEED => null]);
        self::markRead($articles[1]);

        self::followInTheIndex(self::READER, [self::FEED => 'Renamed']);

        static::assertSame([$articles[0]->toRfc4122()], self::unread());
    }

    public function testTheReadStateStaysWhenTheAccountLeavesTheFeedAndTheReturnAddsWhatItNeverHad(): void
    {
        $articles = self::addArticles(self::FEED, count: 3, from: '2026-11-20 10:00');
        self::lastReadingFound(2);
        self::followInTheIndex(self::READER, [self::FEED => null]);
        self::markRead($articles[2]);
        self::followInTheIndex(self::READER, []);
        static::assertSame([$articles[1]->toRfc4122()], self::unread());

        $published = self::addArticles(self::FEED, count: 1, from: '2026-11-21 10:00', prefix: 'While away');
        self::lastReadingFound(2);
        self::followInTheIndex(self::READER, [self::FEED => null]);

        static::assertSame([$published[0]->toRfc4122(), $articles[1]->toRfc4122()], self::unread());
    }

    private static function lastReadingFound(?int $entries): void
    {
        self::service(Connection::class)->executeStatement('UPDATE feed SET entry_count = ?', [$entries]);
    }

    /**
     * As the reader would leave it: the row of the article becomes read.
     */
    private static function markRead(Uuid $article): void
    {
        self::service(Connection::class)->executeStatement(<<<'SQL'
            INSERT INTO account_article (account_id, address_key, article_id, feed_id, published_at, arrival, read_at)
            SELECT account.account_id, article.address_key, article.article_id, article.feed_id, article.published_at,
                article.rowid, CURRENT_TIMESTAMP
            FROM account, article WHERE account.did = :did AND article.article_id = :article
            ON CONFLICT (account_id, address_key) DO UPDATE SET unread = 0, read_at = excluded.read_at
            SQL, ['did' => self::READER, 'article' => $article->toBinary()], ['article' => ParameterType::BINARY]);
    }

    /**
     * @return list<string> the unread articles of the reader, the most recent first
     */
    private static function unread(): array
    {
        $ids = self::service(Connection::class)->fetchFirstColumn(<<<'SQL'
            SELECT account_article.article_id FROM account_article
            JOIN account ON account.account_id = account_article.account_id
            WHERE account.did = ? AND account_article.unread = 1
            ORDER BY account_article.published_at DESC, account_article.article_id DESC
            SQL, [self::READER]);

        return array_map(static fn(mixed $id): string => Uuid::fromBinary(
            \is_string($id) ? $id : '',
        )->toRfc4122(), $ids);
    }
}
