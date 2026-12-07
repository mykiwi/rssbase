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
     * The condition on "article" of the page of a feed that the account follows. The ids are integers that the
     * database gave. One feed keeps the page in the order of the index of the feed. An old address shows the articles
     * seen before the move, and a copy that the new address publishes again, with the same identity, shows once: as the
     * old article, with its state for the account.
     *
     * @return array{string, array<string, string>} the condition, and its parameters
     */
    public function articlesOfFeedPage(Did $did, string $feedKey): array
    {
        /** @var array<int, ?string> $feeds the moment of the move of each old address, null for the followed feed */
        $feeds = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllKeyValue(
                <<<'SQL'
                    SELECT account_feed.feed_id, NULL FROM account
                    JOIN account_feed ON account_feed.account_id = account.account_id
                    JOIN feed ON feed.feed_id = account_feed.feed_id
                    WHERE account.did = :did AND feed.record_key = :feed
                    UNION ALL
                    SELECT moved_feed.from_feed_id, moved_feed.moved_at FROM account
                    JOIN account_feed ON account_feed.account_id = account.account_id
                    JOIN feed ON feed.feed_id = account_feed.feed_id
                    JOIN moved_feed ON moved_feed.account_id = account.account_id
                        AND moved_feed.to_feed_id = account_feed.feed_id
                    WHERE account.did = :did AND feed.record_key = :feed
                    SQL,
                ['did' => $did->value, 'feed' => $feedKey],
            );
        $followed = array_search(null, $feeds, strict: true);
        $moves = array_filter($feeds, static fn(?string $movedAt): bool => null !== $movedAt);

        return match (true) {
            false === $followed => ['0 = 1', []],
            [] === $moves => ["article.feed_id = {$followed}", []],
            default => self::withOldAddresses($followed, $moves),
        };
    }

    /**
     * @param array<int, string> $moves the moment of the move of each old address, by feed
     *
     * @return array{string, array<string, string>}
     */
    private static function withOldAddresses(int $followed, array $moves): array
    {
        $old = [];
        $parameters = [];
        foreach ($moves as $feed => $movedAt) {
            $old[] = "(%1\$s.feed_id = {$feed} AND %1\$s.first_seen_at <= :moved_{$feed})";
            $parameters["moved_{$feed}"] = $movedAt;
        }

        $old = implode(' OR ', $old);

        return [
            \sprintf(
                '((article.feed_id = %d AND NOT EXISTS (SELECT 1 FROM article AS copy WHERE copy.identity = article.identity AND (%s))) OR %s)',
                $followed,
                \sprintf($old, 'copy'),
                \sprintf($old, 'article'),
            ),
            $parameters,
        ];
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
