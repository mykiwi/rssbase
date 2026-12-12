<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Article\ReadState;
use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Repository\AccountRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;

final class ReadStateTest extends KernelTestCase
{
    use AddsArticles;
    use ClockSensitiveTrait;
    use GetsServices;
    use ResetsTheReading;

    private const string FEED = 'https://blog.fake.test/feed.xml';
    private const string OTHER = 'https://other.fake.test/feed.xml';

    private ClockInterface $clock;

    /** @var list<Uuid> unread for Alice and Bob, the oldest first */
    private array $articles;

    /** An article of the feed older than the subscriptions: neither unread nor read. */
    private Uuid $earlier;

    private Uuid $notFollowed;

    protected function setUp(): void
    {
        $this->clock = self::mockTime(new \DateTimeImmutable('2026-12-03 10:00:00'));
        self::resetTheReading();
        $this->earlier = self::addArticles(self::FEED, count: 1, from: '2026-11-01 10:00', prefix: 'Earlier')[0];
        // The feed no longer publishes it when the accounts subscribe.
        self::service(Connection::class)->executeStatement('UPDATE feed SET entry_count = 0');
        foreach ([
            FakeAtProtoNetwork::ALICE => FakeAtProtoNetwork::ALICE_DID,
            FakeAtProtoNetwork::BOB => FakeAtProtoNetwork::BOB_DID,
        ] as $handle => $did) {
            self::service(AccountRepository::class)->recordLogin(Did::fromString($did), Handle::fromString($handle));
            self::followInTheIndex($did, [self::FEED => null]);
        }

        $this->articles = self::addArticles(self::FEED, count: 3, from: '2026-11-20 10:00');
        $this->notFollowed = self::addArticles(self::OTHER, count: 1, from: '2026-11-20 10:00')[0];
    }

    public function testMarkingReadMovesOnlyTheUnreadArticlesOfTheAccountAllAtOneDate(): void
    {
        [$first, $second, $third] = $this->articles;

        $marked = self::readState()->markRead(self::alice(), [$first, $second, $this->earlier, $this->notFollowed]);

        // RETURNING gives the rows in no set order.
        static::assertEqualsCanonicalizing([$first, $second], $marked);
        static::assertSame([$third->toRfc4122()], self::unread(FakeAtProtoNetwork::ALICE_DID));
        static::assertSame(
            [[$first->toRfc4122(), '2026-12-03 10:00:00'], [$second->toRfc4122(), '2026-12-03 10:00:00']],
            self::read(FakeAtProtoNetwork::ALICE_DID),
        );
        static::assertCount(3, self::unread(FakeAtProtoNetwork::BOB_DID));
        static::assertSame([], self::readState()->markRead(self::alice(), [$first, $second]));
    }

    public function testMarkingUnreadPutsTheReadArticlesBack(): void
    {
        self::readState()->markRead(self::alice(), $this->articles);

        self::readState()->markUnread(self::alice(), [$this->articles[0], $this->earlier]);

        static::assertSame([$this->articles[0]->toRfc4122()], self::unread(FakeAtProtoNetwork::ALICE_DID));
        static::assertCount(2, self::read(FakeAtProtoNetwork::ALICE_DID));
    }

    public function testOpeningMakesAnUnreadOrEarlierArticleReadAndAReadOneKeepsItsDate(): void
    {
        self::readState()->open(self::alice(), $this->articles[0]);
        self::readState()->open(self::alice(), $this->earlier);
        $this->clock->sleep(3600);
        self::readState()->open(self::alice(), $this->articles[0]);
        self::readState()->open(self::alice(), $this->notFollowed);

        static::assertEqualsCanonicalizing(
            [
                [$this->articles[0]->toRfc4122(), '2026-12-03 10:00:00'],
                [$this->earlier->toRfc4122(), '2026-12-03 10:00:00'],
            ],
            self::read(FakeAtProtoNetwork::ALICE_DID),
        );
        static::assertCount(2, self::unread(FakeAtProtoNetwork::ALICE_DID));
        static::assertSame([], self::read(FakeAtProtoNetwork::BOB_DID));
    }

    private static function readState(): ReadState
    {
        return self::service(ReadState::class);
    }

    private static function alice(): Did
    {
        return Did::fromString(FakeAtProtoNetwork::ALICE_DID);
    }

    /**
     * @return list<string> the unread articles of the account, the oldest first
     */
    private static function unread(string $did): array
    {
        return array_column(self::fetch('account_article.unread = 1', $did, columns: ''), 0);
    }

    /**
     * @return list<array{string, string}> the read articles of the account and their date of reading
     */
    private static function read(string $did): array
    {
        return self::fetch('account_article.read_at IS NOT NULL', $did, columns: ', account_article.read_at');
    }

    /**
     * @return list<array{string, string}> the article shown by each row of the account that matches the condition
     */
    private static function fetch(string $condition, string $did, string $columns): array
    {
        $rows = self::service(Connection::class)->fetchAllNumeric("SELECT account_article.article_id{$columns}
            FROM account_article JOIN account ON account.account_id = account_article.account_id
            WHERE account.did = ? AND {$condition} ORDER BY account_article.published_at", [$did]);

        return array_map(static fn(array $row): array => [
            Uuid::fromBinary(\is_string($row[0]) ? $row[0] : '')->toRfc4122(),
            \is_string($row[1] ?? null) ? $row[1] : '',
        ], $rows);
    }
}
