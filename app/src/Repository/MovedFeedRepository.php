<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Entity\MovedFeed;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The old addresses of the feeds that each account follows (App\Entity\MovedFeed), in SQL.
 *
 * @extends ServiceEntityRepository<MovedFeed>
 */
final class MovedFeedRepository extends ServiceEntityRepository
{
    /**
     * Seconds during which the old addresses of a feed that the account left stay: "Undo" finds them again.
     */
    private const int ORPHAN_DELAY = 86_400;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MovedFeed::class);
    }

    /**
     * The account follows the feed $to instead of the feed $from: the articles of $from, and of the addresses that led
     * to it, show under $to. Going back to an older address follows that feed again, without a memo.
     */
    public function record(Did $did, string $from, string $to, \DateTimeImmutable $now): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $parameters = ['did' => $did->value, 'from' => $from, 'to' => $to, 'now' => $now];
        $types = ['now' => Types::DATETIME_IMMUTABLE];
        $account = '(SELECT account_id FROM account WHERE did = :did)';

        $connection->transactional(static function () use ($connection, $parameters, $types, $account): void {
            $connection->executeStatement(<<<SQL
                UPDATE moved_feed SET to_feed_id = (SELECT feed_id FROM feed WHERE record_key = :to), orphaned_at = NULL
                WHERE account_id = {$account} AND to_feed_id = (SELECT feed_id FROM feed WHERE record_key = :from)
                SQL, $parameters, $types);
            $connection->executeStatement(<<<SQL
                INSERT INTO moved_feed (account_id, from_feed_id, to_feed_id, moved_at)
                SELECT {$account}, origin.feed_id, target.feed_id, :now
                FROM feed AS origin, feed AS target
                WHERE origin.record_key = :from AND target.record_key = :to
                ON CONFLICT (account_id, from_feed_id) DO UPDATE
                    SET to_feed_id = excluded.to_feed_id, moved_at = excluded.moved_at, orphaned_at = NULL
                SQL, $parameters, $types);
            $connection->executeStatement(<<<SQL
                DELETE FROM moved_feed WHERE account_id = {$account} AND from_feed_id = to_feed_id
                SQL, $parameters, $types);
        });
    }

    /**
     * The account follows these feeds itself: none of them is an old address any longer.
     *
     * @param list<string> $keys
     */
    public function forgetFrom(Did $did, array $keys): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                DELETE FROM moved_feed
                WHERE account_id = (SELECT account_id FROM account WHERE did = :did)
                AND from_feed_id IN (SELECT feed_id FROM feed WHERE record_key IN (:keys))
                SQL, ['did' => $did->value, 'keys' => $keys], ['keys' => ArrayParameterType::STRING]);
    }

    /**
     * The old addresses of a feed that an account no longer follows wait a day, then go: "Undo" finds them in the
     * meantime. Those of an account absent since $readerSince stay: its index waits for its next visit, which follows
     * the new feed again. The dates are those of the database, which alone writes them.
     */
    public function purge(\DateTimeImmutable $readerSince): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $followed = <<<'SQL'
            EXISTS (
                SELECT 1 FROM account_feed
                WHERE account_feed.account_id = moved_feed.account_id AND account_feed.feed_id = moved_feed.to_feed_id
            )
            SQL;

        $connection->executeStatement(
            "UPDATE moved_feed SET orphaned_at = NULL WHERE orphaned_at IS NOT NULL AND {$followed}",
        );
        $connection->executeStatement(<<<SQL
            UPDATE moved_feed SET orphaned_at = datetime('now')
            WHERE orphaned_at IS NULL AND NOT {$followed}
            AND account_id IN (SELECT account_id FROM account WHERE last_seen_at >= :reader_since)
            SQL, ['reader_since' => $readerSince], ['reader_since' => Types::DATETIME_IMMUTABLE]);
        $connection->executeStatement(\sprintf(
            "DELETE FROM moved_feed WHERE orphaned_at < datetime('now', '-%d seconds')",
            self::ORPHAN_DELAY,
        ));
    }
}
