<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Entity\AccountFeed;
use App\Feed\FailingFeed;
use App\Feed\FeedFailure;
use App\Subscription\FollowedFeed;
use App\Subscription\Subscription;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AccountFeed>
 */
final class AccountFeedRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly FeedRepository $feeds,
    ) {
        parent::__construct($registry, AccountFeed::class);
    }

    /**
     * Makes the index of the account match its subscriptions, in one transaction: the feeds that RssBase does not
     * know yet are added, due now, and the feeds that the account left are removed from its index.
     *
     * @param list<Subscription> $subscriptions
     */
    public function follow(Did $did, array $subscriptions, \DateTimeImmutable $now): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $this->feeds->addMissing(array_map(static fn(Subscription $s) => $s->feed, $subscriptions), $now);

        $connection->transactional(static function () use ($connection, $did, $subscriptions): void {
            foreach ($subscriptions as $subscription) {
                $connection->executeStatement(
                    <<<'SQL'
                        INSERT INTO account_feed (account_id, feed_id, title)
                        SELECT account.account_id, feed.feed_id, :title FROM account, feed
                        WHERE account.did = :did AND feed.record_key = :key
                        ON CONFLICT (account_id, feed_id) DO UPDATE SET title = excluded.title
                        WHERE account_feed.title IS NOT excluded.title
                        SQL,
                    ['title' => $subscription->title, 'did' => $did->value, 'key' => $subscription->key()],
                );
            }

            $connection->executeStatement(<<<'SQL'
                DELETE FROM account_feed
                WHERE account_id = (SELECT account_id FROM account WHERE did = :did)
                AND feed_id NOT IN (SELECT feed_id FROM feed WHERE record_key IN (:keys))
                SQL, [
                'did' => $did->value,
                'keys' => array_map(
                    static fn(Subscription $subscription): string => $subscription->key(),
                    $subscriptions,
                ),
            ], ['keys' => ArrayParameterType::STRING]);
        });
    }

    /**
     * The feeds of the account, or the one of them, that were never read, or not since this date.
     *
     * @return list<string> their keys
     */
    public function findUnreadSince(Did $did, \DateTimeImmutable $since, ?string $feedKey = null): array
    {
        /** @var list<string> */
        return $this
            ->getEntityManager()
            ->getConnection()
            ->fetchFirstColumn(<<<'SQL'
                SELECT feed.record_key FROM account
                JOIN account_feed ON account_feed.account_id = account.account_id
                JOIN feed ON feed.feed_id = account_feed.feed_id
                WHERE account.did = :did AND (feed.last_fetched_at IS NULL OR feed.last_fetched_at < :since)
                AND (:feed IS NULL OR feed.record_key = :feed)
                SQL, [
                'did' => $did->value,
                'since' => $since,
                'feed' => $feedKey,
            ], ['since' => Types::DATETIME_IMMUTABLE]);
    }

    /**
     * Removes the index of the accounts that have not come back since this date: their feeds are no longer read.
     * Their next visit rebuilds it.
     */
    public function removeAbsentSince(\DateTimeImmutable $since): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                DELETE FROM account_feed WHERE account_id IN (
                    SELECT account_id FROM account WHERE last_seen_at IS NULL OR last_seen_at < :since
                )
                SQL, ['since' => $since], ['since' => Types::DATETIME_IMMUTABLE]);
    }

    /**
     * The feeds of the account whose last reading failed.
     *
     * @return array<string, FailingFeed> by the key of the feed
     */
    public function findFailingFor(Did $did): array
    {
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<'SQL'
                    SELECT feed.record_key, feed.failure, feed.last_succeeded_at FROM account
                    JOIN account_feed ON account_feed.account_id = account.account_id
                    JOIN feed ON feed.feed_id = account_feed.feed_id
                    WHERE account.did = :did AND feed.failure IS NOT NULL
                    SQL,
                ['did' => $did->value],
            );

        $failing = [];
        foreach ($rows as $row) {
            /** @var array{record_key: string, failure: string, last_succeeded_at: ?string} $row */
            $failure = FeedFailure::tryFrom($row['failure']);
            if (null === $failure) {
                continue;
            }

            $failing[$row['record_key']] = new FailingFeed(
                $failure,
                null === $row['last_succeeded_at']
                    ? null
                    : new \DateTimeImmutable($row['last_succeeded_at'], new \DateTimeZone('UTC')),
            );
        }

        return $failing;
    }

    public function findFollowed(Did $did, string $feedKey): ?FollowedFeed
    {
        $row = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAssociative(
                <<<'SQL'
                    SELECT feed.record_key, COALESCE(account_feed.title, feed.title, feed.url) AS title, feed.site_url
                    FROM account
                    JOIN account_feed ON account_feed.account_id = account.account_id
                    JOIN feed ON feed.feed_id = account_feed.feed_id
                    WHERE account.did = :did AND feed.record_key = :key
                    SQL,
                ['did' => $did->value, 'key' => $feedKey],
            );

        if (false === $row) {
            return null;
        }

        /** @var array{record_key: string, title: string, site_url: ?string} $row */
        return new FollowedFeed($row['record_key'], $row['title'], $row['site_url']);
    }
}
