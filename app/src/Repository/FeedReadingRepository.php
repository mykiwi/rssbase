<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\FeedReadingDay;
use App\Feed\FeedFailure;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The history of the readings of the feeds, feed_reading_day: a row for each feed and each day in UTC when RssBase
 * read it, with its number of readings and of failures by kind.
 *
 * @extends ServiceEntityRepository<FeedReadingDay>
 */
final class FeedReadingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FeedReadingDay::class);
    }

    /**
     * Counts a reading, in a statement of its own: it counts an attempt that took place, whether the state of the feed
     * that the caller writes next is written or not.
     *
     * @param ?FeedFailure $failure null for a reading that succeeded
     */
    public function countReading(int $feedId, ?FeedFailure $failure, \DateTimeImmutable $at): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(
                <<<'SQL'
                    INSERT INTO feed_reading_day (feed_id, day, reading_count, unreachable_count, unreadable_count,
                        not_found_count)
                    VALUES (:feed, :day, 1, :unreachable, :unreadable, :not_found)
                    ON CONFLICT (feed_id, day) DO UPDATE SET
                        reading_count = feed_reading_day.reading_count + 1,
                        unreachable_count = feed_reading_day.unreachable_count + excluded.unreachable_count,
                        unreadable_count = feed_reading_day.unreadable_count + excluded.unreadable_count,
                        not_found_count = feed_reading_day.not_found_count + excluded.not_found_count
                    SQL,
                [
                    'feed' => $feedId,
                    'day' => $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d'),
                    'unreachable' => (int) (FeedFailure::Unreachable === $failure),
                    'unreadable' => (int) (FeedFailure::Unreadable === $failure),
                    'not_found' => (int) (FeedFailure::NotFound === $failure),
                ],
            );
    }

    /**
     * @return list<array{day: string, readings: int, unreachable: int, unreadable: int, not_found: int}> every day
     *                                                                                                     when RssBase
     *                                                                                                     read the
     *                                                                                                     feed, in order
     */
    public function days(string $feedKey): array
    {
        /** @var list<array{day: string, readings: int, unreachable: int, unreadable: int, not_found: int}> */
        return $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<'SQL'
                    SELECT feed_reading_day.day, feed_reading_day.reading_count AS readings,
                        feed_reading_day.unreachable_count AS unreachable,
                        feed_reading_day.unreadable_count AS unreadable,
                        feed_reading_day.not_found_count AS not_found
                    FROM feed
                    JOIN feed_reading_day ON feed_reading_day.feed_id = feed.feed_id
                    WHERE feed.record_key = :key
                    ORDER BY feed_reading_day.day
                    SQL,
                ['key' => $feedKey],
            );
    }
}
