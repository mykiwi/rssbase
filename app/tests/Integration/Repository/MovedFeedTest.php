<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Article\ArticleLine;
use App\Article\ReadLine;
use App\Article\ReadState;
use App\Article\Shelf;
use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Repository\AccountArticleRepository;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountFeedRows;
use App\Repository\AccountRepository;
use App\Repository\ArticleRepository;
use App\Repository\FeedRepository;
use App\Repository\ReadArticleRepository;
use App\Repository\ShelvedArticleRepository;
use App\Repository\UnreadArticleRepository;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The articles of the old address of a feed stay with the account under the subscription that replaced it.
 */
final class MovedFeedTest extends KernelTestCase
{
    use AddsArticles;
    use GetsServices;
    use ResetsTheReading;

    private const string OLD = 'https://old.fake.test/feed.xml';
    private const string NEW = 'https://new.fake.test/feed.xml';
    private const string NEXT = 'https://next.fake.test/feed.xml';

    private Did $alice;

    protected function setUp(): void
    {
        self::resetTheReading();
        $this->alice = Did::fromString(FakeAtProtoNetwork::ALICE_DID);
        self::service(AccountRepository::class)
            ->recordLogin($this->alice, Handle::fromString(FakeAtProtoNetwork::ALICE));
        self::service(Connection::class)->executeStatement('UPDATE account SET last_seen_at = CURRENT_TIMESTAMP');
    }

    public function testTheListsShowTheArticlesOfTheOldAddressUnderTheNewOne(): void
    {
        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, [self::OLD => 'Letters']);
        $old = self::addArticles(self::OLD, count: 3, from: '2026-11-01 10:00', prefix: 'Old');
        self::service(ReadState::class)->markRead($this->alice, [$old[0]]);
        self::service(AccountArticleRepository::class)
            ->shelve($this->alice, [$old[1]], Shelf::Favorites, new \DateTimeImmutable());
        self::addArticles(self::NEW, count: 2, from: '2026-11-02 10:00', prefix: 'New');
        self::service(Connection::class)->executeStatement('UPDATE feed SET last_succeeded_at = CURRENT_TIMESTAMP');

        $this->move(self::OLD, self::NEW);

        $newKey = self::feedAddress(self::NEW)->recordKey();
        $unread = self::service(UnreadArticleRepository::class)->findLines($this->alice, null, null);
        static::assertSame(['Old 2', 'Old 1'], self::titles($unread));
        static::assertSame(
            [$newKey],
            array_values(array_unique(array_map(static fn(ArticleLine $line): string => $line->feed->key, $unread))),
        );
        static::assertSame(2, self::service(UnreadArticleRepository::class)->countOf($this->alice, cap: 1000));
        static::assertSame([$newKey => 2], self::service(UnreadArticleRepository::class)->countByFeed($this->alice));
        static::assertSame(
            ['Old 0'],
            self::titles(array_map(
                static fn(ReadLine $read): ArticleLine => $read->line,
                self::service(ReadArticleRepository::class)->findLines($this->alice, null, null),
            )),
        );
        static::assertSame(
            ['Old 1'],
            self::titles(
                self::service(ShelvedArticleRepository::class)->findLines($this->alice, Shelf::Favorites, null, null),
            ),
        );
        static::assertSame(
            ['New 1', 'New 0', 'Old 2', 'Old 1', 'Old 0'],
            self::titles(self::service(ArticleRepository::class)->findLines($this->alice, $newKey, null, null)),
        );
        static::assertSame(
            $newKey,
            self::service(ArticleRepository::class)->findReadable($this->alice, $old[2])?->line->feed->key,
        );

        self::addArticles(self::NEW, count: 1, from: '2026-11-03 10:00', prefix: 'Later');
        static::assertSame(
            ['Later 0', 'Old 2', 'Old 1'],
            self::titles(self::service(UnreadArticleRepository::class)->findLines($this->alice, null, null)),
        );

        // The old address publishes after the move, and the new one publishes an old article again.
        self::addArticles(self::OLD, count: 1, from: '+1 day', prefix: 'Gone');
        self::service(Connection::class)
            ->executeStatement(
                <<<'SQL'
                    INSERT INTO article (
                        article_id, feed_id, identity, url, address_key, title, published_at, first_seen_at,
                        reading_minutes
                    )
                    SELECT randomblob(16), (SELECT feed_id FROM feed WHERE url = :new), identity, url, address_key,
                        title, published_at, CURRENT_TIMESTAMP, reading_minutes
                    FROM article WHERE title = 'Old 2'
                    SQL,
                ['new' => self::NEW],
            );
        static::assertSame(
            ['Later 0', 'New 1', 'New 0', 'Old 2', 'Old 1', 'Old 0'],
            self::titles(self::service(ArticleRepository::class)->findLines($this->alice, $newKey, null, null)),
        );
    }

    public function testAnOldAddressFollowedAgainShowsItsArticlesUnderItself(): void
    {
        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, [self::OLD => 'Letters']);
        self::addArticles(self::OLD, count: 2, from: '2026-11-01 10:00', prefix: 'Old');
        $this->move(self::OLD, self::NEW);

        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, [self::OLD => 'Letters']);

        $unread = self::service(UnreadArticleRepository::class)->findLines($this->alice, null, null);
        static::assertSame(['Old 1', 'Old 0'], self::titles($unread));
        static::assertSame(self::feedAddress(self::OLD)->recordKey(), $unread[0]->feed->key ?? null);
        static::assertSame(0, (int) self::service(Connection::class)->fetchOne('SELECT COUNT(*) FROM moved_feed'));
    }

    public function testTheOldFeedIsNoLongerReadForTheAccount(): void
    {
        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, [self::OLD => null]);
        self::addArticles(self::NEW, count: 1, from: '2026-11-02 10:00');

        $this->move(self::OLD, self::NEW);

        $now = new \DateTimeImmutable();
        static::assertSame(
            [self::feedAddress(self::NEW)->recordKey()],
            self::service(AccountFeedRepository::class)->takeUnreadSince($this->alice, $now, $now, null),
        );
    }

    public function testEachAddressOfAChainShowsUnderTheLastOneAndGoingBackFollowsTheOldFeedAgain(): void
    {
        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, [self::OLD => null]);
        self::addArticles(self::OLD, count: 1, from: '2026-11-01 10:00', prefix: 'Old');
        self::addArticles(self::NEW, count: 1, from: '2026-11-02 10:00', prefix: 'New');
        self::addArticles(self::NEXT, count: 1, from: '2026-11-03 10:00', prefix: 'Next');

        $this->move(self::OLD, self::NEW);
        $this->move(self::NEW, self::NEXT);

        $nextKey = self::feedAddress(self::NEXT)->recordKey();
        static::assertSame(
            ['Next 0', 'New 0', 'Old 0'],
            self::titles(self::service(ArticleRepository::class)->findLines($this->alice, $nextKey, null, null)),
        );

        $this->move(self::NEXT, self::OLD);

        $oldKey = self::feedAddress(self::OLD)->recordKey();
        static::assertSame(
            ['Next 0', 'New 0', 'Old 0'],
            self::titles(self::service(ArticleRepository::class)->findLines($this->alice, $oldKey, null, null)),
        );
        static::assertSame(2, (int) self::service(Connection::class)->fetchOne('SELECT COUNT(*) FROM moved_feed'));
    }

    public function testTheOldAddressesOfAFeedLeftGoADayLaterAndComeBackWithItBefore(): void
    {
        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, [self::OLD => null]);
        self::addArticles(self::OLD, count: 1, from: '2026-11-01 10:00');
        $this->move(self::OLD, self::NEW);
        $since = new \DateTimeImmutable('-30 days');
        $connection = self::service(Connection::class);

        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, []);
        self::service(AccountFeedRepository::class)->removeAbsentSince($since);
        static::assertSame(
            1,
            (int) $connection->fetchOne('SELECT COUNT(*) FROM moved_feed WHERE orphaned_at IS NOT NULL'),
        );

        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, [self::NEW => null]);
        self::service(AccountFeedRepository::class)->removeAbsentSince($since);
        static::assertSame(
            0,
            (int) $connection->fetchOne('SELECT COUNT(*) FROM moved_feed WHERE orphaned_at IS NOT NULL'),
        );
        static::assertCount(1, self::service(UnreadArticleRepository::class)->findLines($this->alice, null, null));

        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, []);
        self::service(AccountFeedRepository::class)->removeAbsentSince($since);
        $connection->executeStatement("UPDATE moved_feed SET orphaned_at = datetime('now', '-2 days')");
        self::service(AccountFeedRepository::class)->removeAbsentSince($since);
        static::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM moved_feed'));
    }

    public function testAnOldPrivateAddressIsSparedAndAForgottenFeedLeavesNoShelvedArticle(): void
    {
        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, [self::OLD => null, self::NEXT => null]);
        self::addArticles(self::OLD, count: 1, from: '2026-11-01 10:00');
        $next = self::addArticles(self::NEXT, count: 1, from: '2026-11-01 10:00');
        self::service(AccountArticleRepository::class)
            ->shelve($this->alice, $next, Shelf::Later, new \DateTimeImmutable());
        $feeds = self::service(FeedRepository::class);
        $feeds->markPrivate([self::feedAddress(self::OLD)->recordKey(), self::feedAddress(self::NEXT)->recordKey()]);
        $this->move(self::OLD, self::NEW);
        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, [self::NEW => null]);

        static::assertSame([self::feedAddress(self::NEXT)->recordKey()], $feeds->eraseForgotten(limit: 10));

        $connection = self::service(Connection::class);
        static::assertSame(
            0,
            (int) $connection->fetchOne('SELECT COUNT(*) FROM account_article WHERE later_at IS NOT NULL'),
        );
        static::assertSame(
            1,
            (int) $connection->fetchOne('SELECT COUNT(*) FROM article JOIN feed ON feed.feed_id = article.feed_id WHERE feed.url = ?', [
                self::OLD,
            ]),
        );
    }

    private function move(string $from, string $to): void
    {
        self::service(AccountFeedRows::class)
            ->moved($this->alice, self::subscription($from), self::subscription($to), new \DateTimeImmutable());
    }

    private static function subscription(string $feed): Subscription
    {
        $address = self::feedAddress($feed);

        return new Subscription(
            $address,
            null,
            null,
            new \DateTimeImmutable('2026-10-01'),
            Copies::one(Place::Repository, $address->recordKey()),
        );
    }

    /**
     * @param list<ArticleLine> $lines
     *
     * @return list<string>
     */
    private static function titles(array $lines): array
    {
        return array_map(static fn(ArticleLine $line): string => $line->title, $lines);
    }
}
