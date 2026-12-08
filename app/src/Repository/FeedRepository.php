<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Feed;
use App\Feed\FeedAddress;
use App\Feed\FeedFailure;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Feed>
 */
final class FeedRepository extends ServiceEntityRepository
{
    /**
     * The rows that one INSERT writes: an account may follow thousands of feeds, and SQLite takes 32766 parameters in a
     * statement.
     */
    public const int ROWS_PER_STATEMENT = 500;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Feed::class);
    }

    /**
     * The title and the addresses of the feeds of these keys, by key. A key without a feed is left out.
     *
     * @param list<string> $keys
     *
     * @return array<string, array{title: ?string, site_url: ?string, url: string}>
     */
    public function findSitesByKey(array $keys): array
    {
        if ([] === $keys) {
            return [];
        }

        /** @var list<array{record_key: string, title: ?string, site_url: ?string, url: string}> $rows */
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                'SELECT record_key, title, site_url, url FROM feed WHERE record_key IN (:keys)',
                ['keys' => $keys],
                ['keys' => ArrayParameterType::STRING],
            );

        $sites = [];
        foreach ($rows as $row) {
            $sites[$row['record_key']] = [
                'title' => $row['title'],
                'site_url' => $row['site_url'],
                'url' => $row['url'],
            ];
        }

        return $sites;
    }

    public function findOneByKey(string $recordKey): ?Feed
    {
        return $this->findOneBy(['recordKey' => $recordKey]);
    }

    /**
     * Adds the feeds that RssBase does not know yet, due now. A known feed keeps its address and its readings.
     *
     * @param list<FeedAddress> $addresses
     */
    public function addMissing(array $addresses, \DateTimeImmutable $now): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $connection->transactional(static function () use ($connection, $addresses, $now): void {
            foreach (array_chunk($addresses, self::ROWS_PER_STATEMENT) as $chunk) {
                $values = [];
                $types = [];
                foreach ($chunk as $address) {
                    array_push($values, $address->recordKey(), $address->value, $now);
                    array_push($types, ParameterType::STRING, ParameterType::STRING, Types::DATETIME_IMMUTABLE);
                }

                $connection->executeStatement(
                    'INSERT INTO feed (record_key, url, next_fetch_at) VALUES '
                    . implode(', ', array_fill(0, \count($chunk), value: '(?, ?, ?)'))
                    . ' ON CONFLICT (record_key) DO NOTHING',
                    $values,
                    $types,
                );
            }
        });
    }

    /**
     * The feeds that an account follows in private: they are erased once nobody follows them, with their articles.
     *
     * @param list<string> $recordKeys
     */
    public function markPrivate(array $recordKeys): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(
                'UPDATE feed SET was_private = 1 WHERE was_private = 0 AND record_key IN (:keys)',
                ['keys' => $recordKeys],
                ['keys' => ArrayParameterType::STRING],
            );
    }

    /**
     * A reading that a reader asked for ended, or was not needed: the feed may be asked for again.
     */
    public function endReading(string $recordKey): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement('UPDATE feed SET requested_at = NULL WHERE record_key = :key AND requested_at IS NOT NULL', [
                'key' => $recordKey,
            ]);
    }

    public function save(Feed $feed): void
    {
        $this->getEntityManager()->persist($feed);
        $this->getEntityManager()->flush();
    }

    /**
     * Counts the feeds that RssBase reads, those that an account came back to read since this date, by the result of
     * their last reading: "ok", or the reason of its failure. A feed not read yet counts as ok. The selection starts
     * from the accounts and their index, then finds each feed by its id: 66 ms for 50,000 feeds and 3,000 accounts
     * seen in 30 days, where a look-up of the index for each feed takes 165 ms.
     *
     * @return array<string, int> every state, with zero when no feed is in it
     */
    public function countReadByState(\DateTimeImmutable $readerSince): array
    {
        /** @var array<string, int> $counts */
        $counts = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllKeyValue(<<<'SQL'
                SELECT COALESCE(failure, 'ok'), COUNT(*) FROM feed
                WHERE feed_id IN (
                    SELECT account_feed.feed_id FROM account
                    JOIN account_feed ON account_feed.account_id = account.account_id
                    WHERE account.last_seen_at >= :reader_since
                )
                GROUP BY failure
                SQL, ['reader_since' => $readerSince], ['reader_since' => Types::DATETIME_IMMUTABLE]);

        return [
            ...array_fill_keys(['ok', ...array_column(FeedFailure::cases(), column_key: 'value')], value: 0),
            ...$counts,
        ];
    }

    /**
     * Takes the feeds whose reading is due and that an account came back to read since this date. Their next reading
     * moves an hour ahead: the next beats do not take them again, and a reading that never ends is tried again later.
     *
     * @return list<string> the keys of the feeds taken
     */
    public function takeDue(\DateTimeImmutable $now, \DateTimeImmutable $readerSince, int $limit): array
    {
        $connection = $this->getEntityManager()->getConnection();

        /** @var list<string> */
        return $connection->transactional(static function () use ($connection, $now, $readerSince, $limit): array {
            $due = $connection->fetchAllKeyValue(<<<'SQL'
                SELECT feed_id, record_key FROM feed
                WHERE next_fetch_at <= :now AND EXISTS (
                    SELECT 1 FROM account_feed JOIN account ON account.account_id = account_feed.account_id
                    WHERE account_feed.feed_id = feed.feed_id AND account.last_seen_at >= :reader_since
                )
                ORDER BY next_fetch_at
                LIMIT :limit
                SQL, [
                'now' => $now,
                'reader_since' => $readerSince,
                'limit' => $limit,
            ], ['now' => Types::DATETIME_IMMUTABLE, 'reader_since' => Types::DATETIME_IMMUTABLE, 'limit' => Types::INTEGER]);

            $connection->executeStatement(
                'UPDATE feed SET next_fetch_at = :next WHERE feed_id IN (:ids)',
                ['next' => $now->modify(\sprintf('+%d seconds', Feed::INTERVAL)), 'ids' => array_keys($due)],
                ['next' => Types::DATETIME_IMMUTABLE, 'ids' => ArrayParameterType::INTEGER],
            );

            return array_values($due);
        });
    }

    /**
     * Erases a batch of the feeds that an account followed in private and that nobody follows anymore, with their
     * articles, their read state and their shelves. A feed that a line of an import still has to write in an account
     * is spared, and so is the old address of a feed that an account follows (App\Entity\MovedFeed). All the statements select the same feeds: the oldest first, in the transaction of the
     * caller. The selection
     * scans the feeds without an index: 9 ms for 50,000 feeds, once a minute in the worker, where an index would cost the
     * rebuild of the table that DBAL generates for SQLite.
     *
     * @return list<string> the keys of the feeds erased, whose contents the caller erases too
     */
    public function eraseForgotten(int $limit): array
    {
        $connection = $this->getEntityManager()->getConnection();
        $forgotten = <<<'SQL'
            SELECT feed_id FROM feed
            WHERE was_private = 1 AND NOT EXISTS (SELECT 1 FROM account_feed WHERE account_feed.feed_id = feed.feed_id)
            AND NOT EXISTS (SELECT 1 FROM opml_import_line WHERE opml_import_line.feed_key = feed.record_key)
            AND NOT EXISTS (SELECT 1 FROM moved_feed WHERE moved_feed.from_feed_id = feed.feed_id)
            AND NOT EXISTS (SELECT 1 FROM moved_feed WHERE moved_feed.to_feed_id = feed.feed_id)
            ORDER BY feed_id
            LIMIT :limit
            SQL;

        // SQLite does not enforce the foreign keys here: the read state, the analyses of the articles and the calls to the
        // language model, and the counters of the statistics and the history of the readings of the feed go first,
        // explicitly.
        foreach ([
            'unread_article',
            'read_article',
            'article_analysis',
            'language_model_call',
            'feed_day',
            'feed_section',
            'feed_reading_day',
        ] as $table) {
            $connection->executeStatement(
                "DELETE FROM {$table} WHERE feed_id IN ({$forgotten})",
                ['limit' => $limit],
                ['limit' => Types::INTEGER],
            );
        }

        // Through the articles: shelved_article has no index on feed_id, and this runs every minute.
        $connection->executeStatement(
            "DELETE FROM shelved_article WHERE article_id IN (SELECT article_id FROM article WHERE feed_id IN ({$forgotten}))",
            ['limit' => $limit],
            ['limit' => Types::INTEGER],
        );

        $connection->executeStatement(
            "DELETE FROM article WHERE feed_id IN ({$forgotten})",
            ['limit' => $limit],
            ['limit' => Types::INTEGER],
        );

        /** @var list<string> */
        return $connection->fetchFirstColumn(
            "DELETE FROM feed WHERE feed_id IN ({$forgotten}) RETURNING record_key",
            ['limit' => $limit],
            ['limit' => Types::INTEGER],
        );
    }
}
