<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Feed;
use App\Feed\FeedAddress;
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
}
