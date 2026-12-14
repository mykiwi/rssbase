<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Subscription\ReceivedFeed;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;

/**
 * The articles that an account received from a date on: those of the feeds that it follows, old addresses included,
 * that became unread after its subscription, read since or not, by the date of their copy shown. The rows of a shelf
 * alone have neither state, and the rows of the articles from before the subscription that the account opened or
 * shelved are marked (before_subscription): neither counts.
 *
 * The rows come through the partial index of each state, and count by feed before they meet the index of the feeds:
 * a join for each row took 231 ms for the 16,000 rows of 30 days of a reader of 650 feeds, against 10 ms.
 */
final readonly class ReceivedArticles
{
    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * Each article once, whatever its copies, as "Articles" counts them.
     */
    public function countOf(Did $did, \DateTimeImmutable $since): int
    {
        $rows = self::rows('account_article.feed_id');
        $followed = ArticleCopy::followedFeed('reader.account_id', 'by_feed.feed_id');

        return (int) $this->connection->fetchOne(<<<SQL
            WITH reader AS (SELECT account_id FROM account WHERE did = :did),
            by_feed AS MATERIALIZED (
                SELECT feed_id, COUNT(*) AS received FROM ({$rows}) GROUP BY feed_id
            )
            SELECT COALESCE(SUM(by_feed.received), 0) FROM reader
            CROSS JOIN by_feed
            CROSS JOIN account_feed ON account_feed.account_id = reader.account_id
                AND account_feed.feed_id = {$followed}
            SQL, ['did' => $did->value, 'since' => $since], ['since' => Types::DATETIME_IMMUTABLE]);
    }

    /**
     * The feeds that brought the most articles, then by title: each feed counts its copy of an article, as the counts
     * of unread articles of "Subscriptions" do, so that the feeds may add up to more than countOf().
     *
     * @return list<ReceivedFeed>
     */
    public function topFeeds(Did $did, \DateTimeImmutable $since, int $limit): array
    {
        $rows = self::rows(<<<'SQL'
            account_article.feed_id, account_article.read_at IS NOT NULL AS is_read, account_article.other_copies,
                account_article.copy_feeds
            SQL);
        $shownFeed = ArticleCopy::followedFeed('reader.account_id', 'shown.feed_id');
        $copyShownFeed = ArticleCopy::followedFeed('reader.account_id', 'received.feed_id');
        /** @var list<array{record_key: string, title: string, received: int, read: int}> $counts */
        $counts = $this->connection->fetchAllAssociative(<<<SQL
            WITH reader AS (SELECT account_id FROM account WHERE did = :did),
            received AS MATERIALIZED ({$rows}),
            shown AS MATERIALIZED (
                SELECT feed_id, COUNT(*) AS received, SUM(is_read) AS read FROM received GROUP BY feed_id
            ),
            counts AS (
                SELECT {$shownFeed} AS feed_id, shown.received, shown.read FROM reader CROSS JOIN shown
                UNION ALL
                SELECT copy_feed.value, 1, received.is_read FROM reader
                CROSS JOIN received
                CROSS JOIN json_each(received.copy_feeds) AS copy_feed
                WHERE received.other_copies > 0 AND copy_feed.value IS NOT {$copyShownFeed}
            )
            SELECT feed.record_key, COALESCE(account_feed.title, feed.title, feed.url) AS title,
                SUM(counts.received) AS received, SUM(counts.read) AS read
            FROM reader
            CROSS JOIN counts
            CROSS JOIN account_feed ON account_feed.account_id = reader.account_id
                AND account_feed.feed_id = counts.feed_id
            CROSS JOIN feed ON feed.feed_id = account_feed.feed_id
            GROUP BY account_feed.feed_id
            ORDER BY received DESC, title COLLATE NOCASE, feed.record_key
            LIMIT :limit
            SQL, [
            'did' => $did->value,
            'since' => $since,
            'limit' => $limit,
        ], ['since' => Types::DATETIME_IMMUTABLE, 'limit' => ParameterType::INTEGER]);

        return array_map(
            static fn(array $row): ReceivedFeed => new ReceivedFeed(
                $row['record_key'],
                $row['title'],
                (int) $row['received'],
                (int) $row['read'],
            ),
            $counts,
        );
    }

    /**
     * The rows of the reader received since :since, the unread ones then the read ones, without those of the articles
     * older than the subscription that the account opened or shelved.
     */
    private static function rows(string $columns): string
    {
        return <<<SQL
            SELECT {$columns} FROM reader
            CROSS JOIN account_article ON account_article.account_id = reader.account_id
            WHERE account_article.unread = 1 AND account_article.before_subscription = 0
                AND account_article.published_at >= :since
            UNION ALL
            SELECT {$columns} FROM reader
            CROSS JOIN account_article ON account_article.account_id = reader.account_id
            WHERE account_article.read_at IS NOT NULL AND account_article.before_subscription = 0
                AND account_article.published_at >= :since
            SQL;
    }
}
