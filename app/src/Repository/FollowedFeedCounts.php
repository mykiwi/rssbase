<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Subscription\Place;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Counts of the feeds of the index of an account, as its last visit left it, without reading its PDS.
 */
final readonly class FollowedFeedCounts
{
    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @param non-empty-list<Place> $places the places of the subscriptions to count
     *
     * @return array{public: int, private: int, failing: int} the feeds in its repository, those in a private place, and
     *                                                        those whose last reading failed
     */
    public function of(Did $did, array $places): array
    {
        /** @var array{public: int|string|null, private: int|string|null, failing: int|string|null} $row */
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT COUNT(*) FILTER (WHERE account_feed.place = :public) AS public,
                COUNT(*) FILTER (WHERE account_feed.place <> :public) AS private,
                COUNT(*) FILTER (WHERE feed.failure IS NOT NULL) AS failing
            FROM account
            JOIN account_feed ON account_feed.account_id = account.account_id
            JOIN feed ON feed.feed_id = account_feed.feed_id
            WHERE account.did = :did AND account_feed.place IN (:places)
            SQL, [
            'did' => $did->value,
            'public' => Place::Repository->value,
            'places' => array_map(static fn(Place $place): string => $place->value, $places),
        ], ['places' => ArrayParameterType::STRING]);

        return [
            'public' => (int) $row['public'],
            'private' => (int) $row['private'],
            'failing' => (int) $row['failing'],
        ];
    }
}
