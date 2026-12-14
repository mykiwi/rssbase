<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Feed\SilentFeed;
use App\Feed\Statistics\FeedStatistics;
use App\Subscription\Place;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * The silent feeds of the index of an account (SilentFeed).
 */
final readonly class SilentFeeds
{
    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
    ) {}

    /**
     * The day of the last article comes from feed_day, from the first day of the statistics on. The first reading that
     * succeeded comes from feed_reading_day, which starts on 2026-12-07: a feed that never published and was read only
     * before then is not silent. The day of the first reading is read only for a feed without articles.
     *
     * @param non-empty-list<Place> $places the places of the subscriptions to keep
     *
     * @return array<string, SilentFeed> by the key of the feed
     */
    public function of(Did $did, array $places): array
    {
        /** @var array<string, ?string> $lastDays */
        $lastDays = $this->connection->fetchAllKeyValue(<<<'SQL'
            SELECT followed.record_key, followed.last_day FROM (
                SELECT feed.feed_id, feed.record_key, (
                    SELECT MAX(feed_day.day) FROM feed_day
                    WHERE feed_day.feed_id = feed.feed_id AND feed_day.day >= :first_day
                ) AS last_day
                FROM account
                JOIN account_feed ON account_feed.account_id = account.account_id
                JOIN feed ON feed.feed_id = account_feed.feed_id
                WHERE account.did = :did AND account_feed.place IN (:places) AND feed.failure IS NULL
                    AND feed.last_succeeded_at IS NOT NULL
            ) AS followed
            WHERE COALESCE(followed.last_day, (
                SELECT MIN(feed_reading_day.day) FROM feed_reading_day
                WHERE feed_reading_day.feed_id = followed.feed_id
                    AND feed_reading_day.reading_count > feed_reading_day.unreachable_count
                        + feed_reading_day.unreadable_count + feed_reading_day.not_found_count
            )) < :before
            SQL, [
            'did' => $did->value,
            'first_day' => FeedStatistics::FIRST_DAY,
            'before' => SilentFeed::before($this->clock->now()),
            'places' => array_map(static fn(Place $place): string => $place->value, $places),
        ], ['places' => ArrayParameterType::STRING]);

        return array_map(
            static fn(?string $day): SilentFeed => new SilentFeed(
                null === $day ? null : new \DateTimeImmutable($day, new \DateTimeZone('UTC')),
            ),
            $lastDays,
        );
    }
}
