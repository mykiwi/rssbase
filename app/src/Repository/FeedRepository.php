<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Feed;
use App\Feed\FeedAddress;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Feed>
 */
final class FeedRepository extends ServiceEntityRepository
{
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
            foreach ($addresses as $address) {
                $connection->executeStatement(<<<'SQL'
                    INSERT INTO feed (record_key, url, next_fetch_at) VALUES (:key, :url, :now)
                    ON CONFLICT (record_key) DO NOTHING
                    SQL, [
                    'key' => $address->recordKey(),
                    'url' => $address->value,
                    'now' => $now,
                ], ['now' => Types::DATETIME_IMMUTABLE]);
            }
        });
    }

    public function save(Feed $feed): void
    {
        $this->getEntityManager()->persist($feed);
        $this->getEntityManager()->flush();
    }
}
