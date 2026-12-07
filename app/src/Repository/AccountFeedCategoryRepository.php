<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Entity\AccountFeedCategory;
use App\Subscription\CategoryName;
use App\Subscription\Place;
use App\Subscription\Subscription;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The index of the categories of the feeds that each account follows, written with the rows of account_feed. SQLite
 * does not enforce the foreign keys: the rows of a feed that leaves the index are deleted here, explicitly.
 *
 * @extends ServiceEntityRepository<AccountFeedCategory>
 */
final class AccountFeedCategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AccountFeedCategory::class);
    }

    /**
     * @return array<string, list<string>> the names of each feed of the index, by the key of the feed, in the order of
     *                                     their folded forms
     */
    public function namesOf(Did $did): array
    {
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<'SQL'
                    SELECT feed.record_key, account_feed_category.name FROM account
                    JOIN account_feed_category ON account_feed_category.account_id = account.account_id
                    JOIN feed ON feed.feed_id = account_feed_category.feed_id
                    WHERE account.did = :did
                    ORDER BY account_feed_category.feed_id, account_feed_category.folded
                    SQL,
                ['did' => $did->value],
            );

        $names = [];
        foreach ($rows as $row) {
            /** @var array{record_key: string, name: string} $row */
            $names[$row['record_key']][] = $row['name'];
        }

        return $names;
    }

    /**
     * Writes again the categories of the changed subscriptions.
     *
     * @param array<string, Subscription> $changed by the key of the feed
     */
    public function write(Did $did, array $changed): void
    {
        if ([] === $changed) {
            return;
        }

        $this->remove($did, array_map(strval(...), array_keys($changed)));
        $rows = [];
        foreach ($changed as $key => $subscription) {
            foreach ($subscription->categories->names() as $name) {
                $rows[] = [$key, $name, CategoryName::fold($name)];
            }
        }

        $connection = $this->getEntityManager()->getConnection();
        foreach (array_chunk($rows, FeedRepository::ROWS_PER_STATEMENT) as $chunk) {
            // The WHERE ends the SELECT: without it, SQLite would read ON CONFLICT as the constraint of a join.
            $connection->executeStatement(
                'WITH named (record_key, name, folded) AS (VALUES '
                . implode(', ', array_fill(0, \count($chunk), value: '(?, ?, ?)'))
                . <<<'SQL'
                    )
                    INSERT INTO account_feed_category (account_id, feed_id, name, folded)
                    SELECT account.account_id, feed.feed_id, named.name, named.folded
                    FROM named JOIN feed ON feed.record_key = named.record_key, account
                    WHERE account.did = ?
                    ON CONFLICT (account_id, feed_id, folded) DO NOTHING
                    SQL,
                [...array_merge(...$chunk), $did->value],
            );
        }
    }

    /**
     * @param list<string> $keys the keys of the feeds that leave the index of the account
     */
    public function remove(Did $did, array $keys): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                DELETE FROM account_feed_category
                WHERE account_id = (SELECT account_id FROM account WHERE did = :did)
                AND feed_id IN (SELECT feed_id FROM feed WHERE record_key IN (:keys))
                SQL, ['did' => $did->value, 'keys' => $keys], ['keys' => ArrayParameterType::STRING]);
    }

    /**
     * The categories of the feeds that the index of the account holds in this place leave it.
     */
    public function removePlace(Did $did, Place $place): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(
                <<<'SQL'
                    DELETE FROM account_feed_category
                    WHERE account_id = (SELECT account_id FROM account WHERE did = :did)
                    AND feed_id IN (
                        SELECT account_feed.feed_id FROM account_feed
                        WHERE account_feed.account_id = account_feed_category.account_id AND account_feed.place = :place
                    )
                    SQL,
                ['did' => $did->value, 'place' => $place->value],
            );
    }

    public function removeAbsentSince(\DateTimeImmutable $since): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                DELETE FROM account_feed_category WHERE account_id IN (
                    SELECT account_id FROM account WHERE last_seen_at IS NULL OR last_seen_at < :since
                )
                SQL, ['since' => $since], ['since' => Types::DATETIME_IMMUTABLE]);
    }
}
