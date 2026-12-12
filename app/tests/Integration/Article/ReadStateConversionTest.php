<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Article\ArticleAddress;
use App\Article\LinkedSite;
use App\Article\ReadStateConversion;
use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Feed\FeedAddress;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountRepository;
use App\Subscription\Categories;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The tables that the migration of account_article converts, as temporary tables: SQLite reads them before those of
 * the database, which no longer has them.
 */
final class ReadStateConversionTest extends KernelTestCase
{
    use GetsServices;
    use ResetsTheReading;

    private const string BLOG = 'https://blog.fake.test/feed.xml';
    private const string NEWS = 'https://news.fake.test/rss';
    private const string CHANNEL = 'https://channel.fake.test/rss';
    private const string CAROL = 'did:plc:conversioncarol7abcdefgh';

    private Connection $connection;

    private Uuid $post;

    private Uuid $news;

    private Uuid $channel;

    protected function setUp(): void
    {
        $this->connection = self::service(Connection::class);
        self::resetTheReading();
        self::follow(FakeAtProtoNetwork::ALICE_DID, [
            self::BLOG => [],
            self::NEWS => [],
            self::CHANNEL => ['Aggregator'],
        ]);
        self::follow(FakeAtProtoNetwork::BOB_DID, [self::NEWS => [], self::CHANNEL => []]);
        self::follow(self::CAROL, [self::NEWS => [], self::CHANNEL => ['aggregator']]);

        // The post of the blog, the link of a news site to it, and a message of a channel that relays it.
        $this->post = $this->article(self::BLOG, 'https://blog.fake.test/post?utm_source=rss', null, '2026-11-10');
        $this->news = $this->article(self::NEWS, 'http://blog.fake.test/post', null, '2026-11-12');
        $this->channel = $this->article(
            self::CHANNEL,
            'https://channel.fake.test/5',
            'https://blog.fake.test/post',
            '2026-11-13',
        );

        // The rows of the state come from the old tables only.
        $this->connection->executeStatement('DELETE FROM account_article');
        foreach (['unread_article', 'read_article'] as $table) {
            $readAt = 'read_article' === $table ? ', read_at DATETIME NOT NULL' : '';
            $this->connection->executeStatement(<<<SQL
                CREATE TEMPORARY TABLE {$table} (
                    account_id INTEGER NOT NULL, article_id BLOB NOT NULL, feed_id INTEGER NOT NULL,
                    published_at DATETIME NOT NULL{$readAt}, UNIQUE (account_id, article_id)
                )
                SQL);
        }

        $this->connection->executeStatement(<<<'SQL'
            CREATE TEMPORARY TABLE shelved_article (
                account_id INTEGER NOT NULL, article_id BLOB NOT NULL, shelf VARCHAR(16) NOT NULL,
                feed_id INTEGER NOT NULL, published_at DATETIME NOT NULL, shelved_at DATETIME NOT NULL,
                UNIQUE (account_id, shelf, article_id)
            )
            SQL);
    }

    protected function tearDown(): void
    {
        foreach (['unread_article', 'read_article', 'shelved_article'] as $table) {
            $this->connection->executeStatement("DROP TABLE IF EXISTS temp.{$table}");
        }

        parent::tearDown();
    }

    public function testTheCopiesOfAnArticleMakeOneRowWhereReadWinsAndTheOldestDatesStay(): void
    {
        $this->state('unread_article', FakeAtProtoNetwork::ALICE_DID, $this->post);
        $this->state('read_article', FakeAtProtoNetwork::ALICE_DID, $this->news, ['read_at' => '2026-11-20 08:00:00']);
        $this->state('read_article', FakeAtProtoNetwork::ALICE_DID, $this->channel, [
            'read_at' => '2026-11-21 08:00:00',
        ]);
        $this->state('shelved_article', FakeAtProtoNetwork::ALICE_DID, $this->post, [
            'shelf' => 'favorites',
            'shelved_at' => '2026-11-22 08:00:00',
        ]);
        $this->state('shelved_article', FakeAtProtoNetwork::ALICE_DID, $this->news, [
            'shelf' => 'favorites',
            'shelved_at' => '2026-11-21 09:00:00',
        ]);
        $this->state('shelved_article', FakeAtProtoNetwork::ALICE_DID, $this->channel, [
            'shelf' => 'later',
            'shelved_at' => '2026-11-23 08:00:00',
        ]);
        $this->state('unread_article', FakeAtProtoNetwork::BOB_DID, $this->news);
        $this->state('unread_article', FakeAtProtoNetwork::BOB_DID, $this->channel);
        $this->state('unread_article', self::CAROL, $this->news);

        $this->convert(ReadStateConversion::toAddresses());

        $post = ArticleAddress::keyOf('https://blog.fake.test/post');
        static::assertSame(
            [
                // The original of the blog, with the news site and the channel, which Alice puts in "aggregator".
                [
                    FakeAtProtoNetwork::ALICE_DID,
                    $post,
                    $this->post->toRfc4122(),
                    2,
                    0,
                    '2026-11-20 08:00:00',
                    '2026-11-21 09:00:00',
                    '2026-11-23 08:00:00',
                ],
                // Bob does not follow the blog, and reads the messages of the channel apart.
                [
                    FakeAtProtoNetwork::BOB_DID,
                    ArticleAddress::keyOf('https://channel.fake.test/5'),
                    $this->channel->toRfc4122(),
                    0,
                    1,
                    null,
                    null,
                    null,
                ],
                [FakeAtProtoNetwork::BOB_DID, $post, $this->news->toRfc4122(), 0, 1, null, null, null],
                // Without the blog, the most recent relay.
                [self::CAROL, $post, $this->channel->toRfc4122(), 1, 1, null, null, null],
            ],
            $this->rows(),
        );
    }

    public function testBackEachCopyInTheFeedsThatTheAccountFollowsTakesTheStateOfItsRow(): void
    {
        $this->state('read_article', FakeAtProtoNetwork::ALICE_DID, $this->news, ['read_at' => '2026-11-20 08:00:00']);
        $this->state('shelved_article', FakeAtProtoNetwork::ALICE_DID, $this->post, [
            'shelf' => 'favorites',
            'shelved_at' => '2026-11-22 08:00:00',
        ]);
        $this->state('unread_article', FakeAtProtoNetwork::BOB_DID, $this->news);
        $this->state('unread_article', self::CAROL, $this->news);
        $this->convert(ReadStateConversion::toAddresses());
        foreach (['unread_article', 'read_article', 'shelved_article'] as $table) {
            $this->connection->executeStatement("DELETE FROM temp.{$table}");
        }

        $this->convert(ReadStateConversion::toArticles());

        static::assertEqualsCanonicalizing(
            [
                [FakeAtProtoNetwork::BOB_DID, $this->news->toRfc4122()],
                [self::CAROL, $this->channel->toRfc4122()],
                [self::CAROL, $this->news->toRfc4122()],
            ],
            $this->old('unread_article', ''),
        );
        static::assertEqualsCanonicalizing(
            [
                [FakeAtProtoNetwork::ALICE_DID, $this->channel->toRfc4122(), '2026-11-20 08:00:00'],
                [FakeAtProtoNetwork::ALICE_DID, $this->news->toRfc4122(), '2026-11-20 08:00:00'],
                [FakeAtProtoNetwork::ALICE_DID, $this->post->toRfc4122(), '2026-11-20 08:00:00'],
            ],
            $this->old('read_article', ', read_at'),
        );
        static::assertEqualsCanonicalizing(
            [
                [FakeAtProtoNetwork::ALICE_DID, $this->channel->toRfc4122(), 'favorites'],
                [FakeAtProtoNetwork::ALICE_DID, $this->news->toRfc4122(), 'favorites'],
                [FakeAtProtoNetwork::ALICE_DID, $this->post->toRfc4122(), 'favorites'],
            ],
            $this->old('shelved_article', ', shelf'),
        );
    }

    /**
     * @param array<string, list<string>> $feeds the categories of each feed that the account follows, by address
     */
    private static function follow(string $did, array $feeds): void
    {
        $account = Did::fromString($did);
        self::service(AccountRepository::class)->recordLogin($account, Handle::fromString('reader.fake.test'));
        $subscriptions = [];
        foreach ($feeds as $feed => $categories) {
            $address = FeedAddress::tryFrom($feed) ?? throw new \LogicException("{$feed} is no address.");
            $subscriptions[] = new Subscription(
                $address,
                null,
                null,
                new \DateTimeImmutable(),
                Copies::one(Place::Repository, $address->recordKey()),
                categories: Categories::of($categories),
            );
        }

        self::service(AccountFeedRepository::class)
            ->follow($account, $subscriptions, [Place::Repository], new \DateTimeImmutable());
    }

    /**
     * An article as a reading of its feed keeps it, with its keys.
     */
    private function article(string $feed, string $url, ?string $target, string $published): Uuid
    {
        $id = Uuid::v7();
        $this->connection->executeStatement(<<<'SQL'
            INSERT INTO article (
                article_id, feed_id, identity, url, target_url, address_key, target_key, leaves_site, title,
                published_at, first_seen_at
            )
            SELECT :id, feed_id, :identity, :url, :target, :address_key, :target_key, :leaves_site, :url, :at, :at
            FROM feed WHERE url = :feed
            SQL, [
            'id' => $id->toBinary(),
            'identity' => random_bytes(32),
            'url' => $url,
            'target' => $target,
            'address_key' => ArticleAddress::ofEntry($url, $id),
            'target_key' => ArticleAddress::keyOf($target),
            'leaves_site' => null !== LinkedSite::of($url, $feed),
            'at' => "{$published} 10:00:00",
            'feed' => $feed,
        ], [
            'id' => ParameterType::BINARY,
            'identity' => ParameterType::BINARY,
            'address_key' => ParameterType::BINARY,
            'target_key' => ParameterType::BINARY,
            'leaves_site' => ParameterType::BOOLEAN,
        ]);

        return $id;
    }

    /**
     * A row of an old table, with its other columns: read_at for read_article, shelf and shelved_at for
     * shelved_article.
     *
     * @param array<string, string> $columns
     */
    private function state(string $table, string $did, Uuid $article, array $columns = []): void
    {
        $names = implode('', array_map(static fn(string $column): string => ", {$column}", array_keys($columns)));
        $values = implode('', array_map(static fn(string $column): string => ", :{$column}", array_keys($columns)));
        $this->connection->executeStatement(<<<SQL
            INSERT INTO temp.{$table} (account_id, article_id, feed_id, published_at{$names})
            SELECT account.account_id, article.article_id, article.feed_id, article.published_at{$values}
            FROM account, article WHERE account.did = :did AND article.article_id = :article
            SQL, ['did' => $did, 'article' => $article->toBinary(), ...$columns], ['article' => ParameterType::BINARY]);
    }

    /**
     * @param list<string> $statements
     */
    private function convert(array $statements): void
    {
        $this->connection->transactional(function () use ($statements): void {
            foreach ($statements as $statement) {
                $this->connection->executeStatement($statement);
            }
        });
    }

    /**
     * @return list<array{string, ?string, string, int, int, ?string, ?string, ?string}> each row of account_article:
     *                                                                               the account, the key, the copy
     *                                                                               shown, the other copies, unread,
     *                                                                               and the dates of reading, of
     *                                                                               "Favorites" and of "Read later"
     */
    private function rows(): array
    {
        $rows = $this->connection->fetchAllNumeric(<<<'SQL'
            SELECT account.did, account_article.address_key, account_article.article_id, account_article.other_copies,
                account_article.unread, account_article.read_at, account_article.favorite_at, account_article.later_at
            FROM account_article JOIN account ON account.account_id = account_article.account_id
            ORDER BY account.did, account_article.published_at DESC
            SQL);

        return array_map(
            static function (array $row): array {
                /** @var array{string, string, string, int, int, ?string, ?string, ?string} $row */
                $row[2] = Uuid::fromBinary($row[2])->toRfc4122();

                return $row;
            },
            $rows,
        );
    }

    /**
     * @return list<array{string, string, ...}> the account and the article of each row of the old table, with the
     *                                         columns
     */
    private function old(string $table, string $columns): array
    {
        $rows = $this->connection->fetchAllNumeric(<<<SQL
            SELECT account.did, {$table}.article_id{$columns} FROM temp.{$table}
            JOIN account ON account.account_id = {$table}.account_id
            SQL);

        return array_map(
            static function (array $row): array {
                /** @var array{string, string} $row */
                $row[1] = Uuid::fromBinary($row[1])->toRfc4122();

                return $row;
            },
            $rows,
        );
    }
}
