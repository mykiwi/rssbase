<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Entity\AccountFeed;
use App\Entity\Feed;
use App\Feed\FailingFeed;
use App\Subscription\FollowedFeed;
use App\Subscription\Place;
use App\Subscription\Subscription;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
        private readonly ArticleCopies $copies,
        private readonly AccountFeedRows $rows,
        private readonly AccountFeedCategoryRepository $categories,
    ) {
        parent::__construct($registry, AccountFeed::class);
    }

    /**
     * Makes the index of the account match its subscriptions, in one transaction: the feeds that RssBase does not
     * know yet are added, due now, and the feeds that the account left are removed from its index. Only the places that
     * were read may lose a feed: a session that may not read the library keeps its feeds in the index. A feed followed
     * in private is marked, so that it is erased once nobody follows it. The title and the categories of each feed are
     * those of its subscription. A feed that enters the index brings its most
     * recent articles unread (ArticleCopies::addRecentOf()). A visit that changes nothing writes nothing.
     *
     * @param list<Subscription>    $subscriptions
     * @param non-empty-list<Place> $read          the places that the subscriptions come from
     */
    public function follow(Did $did, array $subscriptions, array $read, \DateTimeImmutable $now): void
    {
        $connection = $this->getEntityManager()->getConnection();
        /** @var array<string, array{title: ?string, place: string}> $indexed */
        $indexed = $connection->fetchAllAssociativeIndexed(
            <<<'SQL'
                SELECT feed.record_key, account_feed.title, account_feed.place FROM account
                JOIN account_feed ON account_feed.account_id = account.account_id
                JOIN feed ON feed.feed_id = account_feed.feed_id
                WHERE account.did = :did
                SQL,
            ['did' => $did->value],
        );

        $categories = $this->categories->namesOf($did);

        $followed = [];
        foreach ($subscriptions as $subscription) {
            $followed[$subscription->key()] = $subscription;
        }

        $changed = array_filter(
            $followed,
            static fn(Subscription $subscription): bool => (
                !\array_key_exists($subscription->key(), $indexed)
                || $indexed[$subscription->key()]['title'] !== $subscription->chosenTitle()
                || $indexed[$subscription->key()]['place'] !== $subscription->copies->place()->value
                || ($categories[$subscription->key()] ?? []) !== $subscription->categories->names()
            ),
        );
        $readPlaces = array_map(static fn(Place $place): string => $place->value, $read);
        $left = array_keys(array_filter(array_diff_key($indexed, $followed), static fn(array $row): bool => \in_array(
            $row['place'],
            $readPlaces,
            strict: true,
        )));

        if ([] === $changed && [] === $left) {
            return;
        }

        $entering = array_diff_key($changed, $indexed);
        $this->feeds->addMissing(
            array_values(array_map(static fn(Subscription $subscription) => $subscription->feed, $entering)),
            $now,
        );
        $connection->transactional(function () use ($did, $changed, $entering, $left): void {
            $this->rows->write($did, $changed);
            $this->copies->addRecentOf($did, array_map(strval(...), array_keys($entering)));

            if ([] !== $left) {
                $this->rows->remove($did, $left);
            }
        });
    }

    /**
     * The feeds that the library lists leave the index of the account, as the user refused RssBase the library.
     */
    public function forgetLibrary(Did $did): void
    {
        $this->categories->removePlace($did, Place::Space);
        /** @var list<string> $left */
        $left = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchFirstColumn(
                <<<'SQL'
                    DELETE FROM account_feed
                    WHERE account_id = (SELECT account_id FROM account WHERE did = :did) AND place = :place
                    RETURNING (SELECT record_key FROM feed WHERE feed.feed_id = account_feed.feed_id)
                    SQL,
                ['did' => $did->value, 'place' => Place::Space->value],
            );
        $this->copies->refreshFeeds($did, $left);
    }

    /**
     * Takes for a reading the feeds of the account, the one of them or those of one of its categories (its folded name),
     * that were never read or not since this date,
     * unless a reading of them is already asked for. Two pages that ask at the same time take each feed once.
     *
     * @return list<string> the keys of the feeds taken
     */
    public function takeUnreadSince(
        Did $did,
        \DateTimeImmutable $since,
        \DateTimeImmutable $now,
        ?string $feedKey,
        ?string $category = null,
    ): array {
        /** @var list<string> */
        return $this
            ->getEntityManager()
            ->getConnection()
            ->fetchFirstColumn(<<<'SQL'
                UPDATE feed SET requested_at = :now
                WHERE feed_id IN (
                    SELECT account_feed.feed_id FROM account
                    JOIN account_feed ON account_feed.account_id = account.account_id
                    WHERE account.did = :did
                )
                AND (last_fetched_at IS NULL OR last_fetched_at < :since)
                AND (requested_at IS NULL OR requested_at <= :expired)
                AND (:feed IS NULL OR record_key = :feed)
                AND (:category IS NULL OR feed_id IN (
                    SELECT account_feed_category.feed_id FROM account
                    JOIN account_feed_category ON account_feed_category.account_id = account.account_id
                    WHERE account.did = :did AND account_feed_category.folded = :category
                ))
                RETURNING record_key
                SQL, [
                'now' => $now,
                'did' => $did->value,
                'since' => $since,
                'expired' => $now->modify(\sprintf('-%d seconds', Feed::REQUEST_TIMEOUT)),
                'feed' => $feedKey,
                'category' => $category,
            ], [
                'now' => Types::DATETIME_IMMUTABLE,
                'since' => Types::DATETIME_IMMUTABLE,
                'expired' => Types::DATETIME_IMMUTABLE,
            ]);
    }

    /**
     * The readings of the feeds of the account, or of the one of them: those read since this date, failed or not, and
     * those asked for that have not ended. A reading whose request expired counts in neither.
     *
     * @return array{read: int, waiting: int}
     */
    public function readingProgress(
        Did $did,
        \DateTimeImmutable $since,
        \DateTimeImmutable $now,
        ?string $feedKey,
        ?string $category = null,
    ): array {
        /** @var array{read: int|string|null, waiting: int|string|null} $row */
        $row = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAssociative(<<<'SQL'
                SELECT
                    COUNT(*) FILTER (WHERE feed.requested_at > :expired) AS waiting,
                    COUNT(*) FILTER (
                        WHERE feed.last_fetched_at >= :since
                            AND (feed.requested_at IS NULL OR feed.requested_at <= :expired)
                    ) AS read
                FROM account
                JOIN account_feed ON account_feed.account_id = account.account_id
                JOIN feed ON feed.feed_id = account_feed.feed_id
                WHERE account.did = :did AND (:feed IS NULL OR feed.record_key = :feed)
                AND (:category IS NULL OR EXISTS (
                    SELECT 1 FROM account_feed_category
                    WHERE account_feed_category.account_id = account.account_id
                        AND account_feed_category.feed_id = feed.feed_id AND account_feed_category.folded = :category
                ))
                SQL, [
                'did' => $did->value,
                'since' => $since,
                'expired' => $now->modify(\sprintf('-%d seconds', Feed::REQUEST_TIMEOUT)),
                'feed' => $feedKey,
                'category' => $category,
            ], ['since' => Types::DATETIME_IMMUTABLE, 'expired' => Types::DATETIME_IMMUTABLE]);

        return ['read' => (int) $row['read'], 'waiting' => (int) $row['waiting']];
    }

    public function hasFeeds(Did $did): bool
    {
        return false !== $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne(
                <<<'SQL'
                    SELECT 1 FROM account JOIN account_feed ON account_feed.account_id = account.account_id
                    WHERE account.did = :did LIMIT 1
                    SQL,
                ['did' => $did->value],
            );
    }

    /**
     * Removes the index of the accounts that have not come back since this date: their feeds are no longer read.
     * Their next visit rebuilds it. The old addresses of the feeds that a present account left go too.
     */
    public function removeAbsentSince(\DateTimeImmutable $since): void
    {
        $this->rows->purgeMoves($since);
        $this->categories->removeAbsentSince($since);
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
                    SELECT feed.record_key, feed.failure, feed.last_succeeded_at, feed.suggested_url,
                        feed.address_searched_at
                    FROM account
                    JOIN account_feed ON account_feed.account_id = account.account_id
                    JOIN feed ON feed.feed_id = account_feed.feed_id
                    WHERE account.did = :did AND feed.failure IS NOT NULL
                    SQL,
                ['did' => $did->value],
            );

        $failing = [];
        foreach ($rows as $row) {
            /** @var array{record_key: string, failure: string, last_succeeded_at: ?string, suggested_url: ?string, address_searched_at: ?string} $row */
            $feed = FailingFeed::fromColumns(
                $row['failure'],
                $row['last_succeeded_at'],
                $row['suggested_url'],
                $row['address_searched_at'],
            );
            if (null !== $feed) {
                $failing[$row['record_key']] = $feed;
            }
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

    /**
     * Counts the subscriptions of all the accounts by their place, in one scan of the index. A count for each place
     * rather than a GROUP BY, which sorts the rows in a temporary tree: 88 ms against 210 ms for 150,000 subscriptions.
     *
     * @return array<string, int> every place
     */
    public function countByPlace(): array
    {
        $columns = [];
        $places = [];
        foreach (Place::cases() as $place) {
            $columns[] = "COUNT(CASE WHEN place = :{$place->value} THEN 1 END) AS \"{$place->value}\"";
            $places[$place->value] = $place->value;
        }

        /** @var array<string, int>|false $counts */
        $counts = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAssociative(\sprintf('SELECT %s FROM account_feed', implode(', ', $columns)), $places);
        if (false === $counts) {
            throw new \LogicException('A count returns one row.');
        }

        return $counts;
    }
}
