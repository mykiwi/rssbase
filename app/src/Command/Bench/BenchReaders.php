<?php

declare(strict_types=1);

namespace App\Command\Bench;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Repository\AccountRepository;
use App\Repository\ArticleCopy;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\DependencyInjection\Attribute\When;

/**
 * The readers of the bench database, their index and their read state, as their visits and readings write them
 * (App\Command\BenchDatabaseCommand).
 */
#[When('dev')]
final readonly class BenchReaders
{
    private const string AGGREGATOR = 'aggregator';

    public function __construct(
        private Connection $connection,
        private AccountRepository $accounts,
    ) {}

    /**
     * The reader follows the feeds, 1 in 13 in private, since a date of the last 400 days: the articles since then are
     * unread or read some hours after they came, an article of the last 2 days unread. Some feeds are in categories,
     * 64 names in all, those of index 0 modulo 40 in "aggregator", and the old addresses show under the feeds of index
     * 1, 14, 27...
     *
     * @param array<int, int> $followed by index
     * @param array<int, int> $moved    the old addresses, by index
     */
    public function addReader(array $followed, array $moved, \DateTimeImmutable $now): void
    {
        $account = $this->account(Bench::READER, 'reader.bench.test', $now);
        foreach ($followed as $index => $feedId) {
            $this->connection->insert('account_feed', [
                'account_id' => $account,
                'feed_id' => $feedId,
                'place' => 0 === ($index % 13) ? 'space' : 'repository',
            ]);
            foreach (self::categories($index) as $category) {
                $this->connection->insert('account_feed_category', [
                    'account_id' => $account,
                    'feed_id' => $feedId,
                    'name' => $category,
                    'folded' => $category,
                ]);
            }
        }
        $this->connection->executeStatement(
            "UPDATE feed SET was_private = 1 WHERE feed_id IN (SELECT feed_id FROM account_feed WHERE place = 'space')",
        );
        foreach ($moved as $index => $feedId) {
            $this->connection->insert('moved_feed', [
                'account_id' => $account,
                'from_feed_id' => $feedId,
                'to_feed_id' => $followed[1 + ($index * 13)],
                'moved_at' => Bench::date($now->modify('-60 days')),
            ]);
        }

        $this->connection->executeStatement(
            'CREATE TEMP TABLE bench_subscription (feed_id INTEGER PRIMARY KEY, since TEXT NOT NULL, unread_share INTEGER NOT NULL)',
        );
        foreach ([...$followed, ...$moved] as $index => $feedId) {
            $this->connection->insert('bench_subscription', [
                'feed_id' => $feedId,
                'since' => Bench::date($now->modify(\sprintf('-%d days', 10 + (($index * 53) % 400)))),
                'unread_share' => \array_key_exists($index, $followed) ? FeedKind::of($index)->unreadShare() : 5,
            ]);
        }
        $this->addRows($account, $now);
        $this->addFavorites($account);
        $this->connection->executeStatement('DROP TABLE bench_subscription');
    }

    /**
     * Readers who follow $count feeds each, some of them those of the reader, with the articles of their last 60 days,
     * 60 % of them read.
     *
     * @param list<int> $feeds
     */
    public function addOthers(int $readers, int $count, array $feeds, \DateTimeImmutable $now): void
    {
        for ($reader = 0; $reader < $readers; ++$reader) {
            $account = $this->account("did:plc:benchother{$reader}", "other{$reader}.bench.test", $now);
            $followed = [];
            for ($feed = 0; $feed < $count; ++$feed) {
                $followed[] = $feeds[(($reader * 131) + ($feed * 17)) % \count($feeds)];
            }
            foreach (array_unique($followed) as $feedId) {
                $this->connection->insert('account_feed', ['account_id' => $account, 'feed_id' => $feedId]);
            }
            $this->connection->executeStatement(<<<'SQL'
                INSERT INTO account_article (account_id, address_key, article_id, feed_id, published_at, arrival,
                    unread, read_at)
                SELECT account_feed.account_id, article.address_key, article.article_id, article.feed_id,
                    article.published_at, article.rowid, abs(article.rowid * 40503) % 10 < 4,
                    CASE WHEN abs(article.rowid * 40503) % 10 >= 4 THEN article.published_at END
                FROM account_feed JOIN article ON article.feed_id = account_feed.feed_id
                WHERE account_feed.account_id = :account AND article.published_at >= :since
                ORDER BY article.leaves_site, article.rowid
                ON CONFLICT (account_id, address_key) DO NOTHING
                SQL, [
                'account' => $account,
                'since' => Bench::date($now->modify('-60 days')),
            ], ['account' => ParameterType::INTEGER]);
        }
    }

    /**
     * The copy shown, the other copies and their feeds of the rows whose key has several articles, as the readings keep
     * them (App\Repository\ArticleCopies).
     */
    public function showCopies(): void
    {
        $this->connection->executeStatement(ArticleCopy::showStatement(<<<'SQL'
            SELECT account_article_id, account_id, address_key FROM account_article
            WHERE address_key IN (SELECT address_key FROM article WHERE leaves_site = 1)
                OR address_key IN (SELECT target_key FROM article WHERE target_key IS NOT NULL)
            SQL));
    }

    private function account(string $did, string $handle, \DateTimeImmutable $now): int
    {
        $this->accounts->recordLogin(Did::fromString($did), Handle::fromString($handle));
        $this->accounts->recordVisit(Did::fromString($did), $now);

        return (int) $this->connection->fetchOne('SELECT account_id FROM account WHERE did = ?', [$did]);
    }

    /**
     * @return list<string>
     */
    private static function categories(int $index): array
    {
        return array_values(array_filter([
            0 === ($index % 40) ? self::AGGREGATOR : null,
            1 === ($index % 7) ? 'news' : null,
            2 === ($index % 5) ? 'tech' : null,
            3 === ($index % 11) ? 'music' : null,
            0 === ($index % 2) ? 'topic ' . (($index * 7) % 120) : null,
        ]));
    }

    /**
     * A row for each key of the articles of the feeds since their subscription (bench_subscription). The originals come
     * first, so that the row of a key starts on one of them.
     */
    private function addRows(int $account, \DateTimeImmutable $now): void
    {
        $followed = ArticleCopy::followedFeed(':account', 'article.feed_id');
        $key = ArticleCopy::key('article', ':account', $followed);
        $this->connection->executeStatement(<<<SQL
            INSERT INTO account_article (account_id, address_key, article_id, feed_id, published_at, arrival,
                unread, read_at)
            SELECT :account, {$key}, article.article_id, article.feed_id, article.published_at, article.rowid,
                article.unread,
                CASE WHEN article.unread = 0
                    THEN min(datetime(article.published_at, '+' || (article.rowid % 48) || ' hours'), :now)
                END
            FROM (
                SELECT article.*, article.rowid AS rowid,
                    article.published_at > :recent
                        OR abs(article.rowid * 2654435761) % 100 < bench_subscription.unread_share AS unread
                FROM article
                JOIN bench_subscription ON bench_subscription.feed_id = article.feed_id
                WHERE article.published_at >= bench_subscription.since
            ) AS article
            WHERE true
            ORDER BY article.leaves_site, article.target_key IS NOT NULL, article.rowid
            ON CONFLICT (account_id, address_key) DO NOTHING
            SQL, [
            'account' => $account,
            'now' => Bench::date($now),
            'recent' => Bench::date($now->modify('-2 days')),
        ], ['account' => ParameterType::INTEGER]);
    }

    /**
     * 200 articles from before the subscription in "Favorites": rows of a shelf alone, neither unread nor read.
     */
    private function addFavorites(int $account): void
    {
        $this->connection->executeStatement(<<<'SQL'
            INSERT INTO account_article (account_id, address_key, article_id, feed_id, published_at, arrival,
                before_subscription, favorite_at)
            SELECT :account, article.address_key, article.article_id, article.feed_id, article.published_at,
                article.rowid, 1, article.published_at
            FROM article
            JOIN bench_subscription ON bench_subscription.feed_id = article.feed_id
            WHERE article.published_at < bench_subscription.since AND article.rowid % 97 = 0
                AND article.leaves_site = 0 AND article.target_key IS NULL
            LIMIT 200
            ON CONFLICT (account_id, address_key) DO NOTHING
            SQL, ['account' => $account], ['account' => ParameterType::INTEGER]);
    }
}
