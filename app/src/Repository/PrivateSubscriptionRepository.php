<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\AtProto\Repo\RecordDatetime;
use App\Entity\PrivateSubscription;
use App\Feed\FeedAddress;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Subscription\SubscriptionRecord;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The private subscriptions that RssBase keeps, read and written in SQL by the DID of their account.
 *
 * @extends ServiceEntityRepository<PrivateSubscription>
 */
final class PrivateSubscriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PrivateSubscription::class);
    }

    /**
     * @return list<Subscription>
     */
    public function findOf(Did $did): array
    {
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<'SQL'
                    SELECT private_subscription.record_key, private_subscription.feed_url, private_subscription.site_url,
                        private_subscription.title, private_subscription.created_at
                    FROM account JOIN private_subscription ON private_subscription.account_id = account.account_id
                    WHERE account.did = :did
                    SQL,
                ['did' => $did->value],
            );

        $subscriptions = [];
        foreach ($rows as $row) {
            /** @var array{record_key: string, feed_url: string, site_url: ?string, title: ?string, created_at: string} $row */
            $feed = FeedAddress::tryFrom($row['feed_url']);
            $createdAt = RecordDatetime::read($row['created_at']);
            if (null !== $feed && null !== $createdAt) {
                $subscriptions[] = new Subscription(
                    $feed,
                    $row['title'],
                    $row['site_url'],
                    $createdAt,
                    Copies::one(Place::Local, $row['record_key']),
                );
            }
        }

        return $subscriptions;
    }

    public function has(Did $did, string $recordKey): bool
    {
        return false !== $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne(
                <<<'SQL'
                    SELECT 1 FROM account JOIN private_subscription ON private_subscription.account_id = account.account_id
                    WHERE account.did = :did AND private_subscription.record_key = :key
                    SQL,
                ['did' => $did->value, 'key' => $recordKey],
            );
    }

    /**
     * @return bool false when the account already holds this key, as the key of a record makes a second subscription to
     *              one feed fail
     */
    public function add(Did $did, Subscription $subscription): bool
    {
        $record = SubscriptionRecord::value($subscription);

        return 1 === $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(
                <<<'SQL'
                    INSERT INTO private_subscription (account_id, record_key, feed_url, site_url, title, created_at)
                    SELECT account_id, :key, :feed_url, :site_url, :title, :created_at FROM account WHERE did = :did
                    ON CONFLICT (account_id, record_key) DO NOTHING
                    SQL,
                [
                    'did' => $did->value,
                    'key' => $subscription->key(),
                    'feed_url' => $record['feedUrl'],
                    'site_url' => $record['siteUrl'] ?? null,
                    'title' => $record['title'] ?? null,
                    'created_at' => $record['createdAt'],
                ],
            );
    }

    /**
     * @param list<string> $recordKeys
     */
    public function remove(Did $did, array $recordKeys): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                DELETE FROM private_subscription
                WHERE account_id = (SELECT account_id FROM account WHERE did = :did) AND record_key IN (:keys)
                SQL, ['did' => $did->value, 'keys' => $recordKeys], ['keys' => ArrayParameterType::STRING]);
    }
}
