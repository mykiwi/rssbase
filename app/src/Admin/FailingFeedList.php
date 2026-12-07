<?php

declare(strict_types=1);

namespace App\Admin;

use App\Feed\FeedFailure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;

/**
 * The feeds whose last reading failed, for /admin/feeds, among those that RssBase still reads: the feeds of an account
 * seen in 30 days, as FeedRepository::countReadByState counts them. The most followed first, then the oldest outage:
 * a feed followed by many accounts that fails since yesterday touches more readers than a site gone for months. Their
 * readers are counted, never named.
 */
final readonly class FailingFeedList
{
    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @param int $offset the feeds of the pages before
     *
     * @return list<array{key: string, title: string, url: string, site_url: ?string, readers: int, failure: FeedFailure, cause: ?string, last_succeeded_at: ?\DateTimeImmutable}>
     */
    public function page(\DateTimeImmutable $readerSince, int $offset, int $limit): array
    {
        /** @var list<array{record_key: string, title: string, url: string, site_url: ?string, readers: int, failure: string, failure_cause: ?string, last_succeeded_at: ?string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT feed.record_key, COALESCE(feed.title, feed.url) AS title, feed.url, feed.site_url,
                (SELECT COUNT(*) FROM account_feed WHERE account_feed.feed_id = feed.feed_id) AS readers,
                feed.failure, feed.failure_cause, feed.last_succeeded_at
            FROM feed
            WHERE feed.failure IS NOT NULL AND feed.feed_id IN (
                SELECT account_feed.feed_id FROM account
                JOIN account_feed ON account_feed.account_id = account.account_id
                WHERE account.last_seen_at >= :reader_since
            )
            ORDER BY readers DESC, feed.last_succeeded_at IS NOT NULL, feed.last_succeeded_at, feed.feed_id
            LIMIT :limit OFFSET :offset
            SQL, [
            'reader_since' => $readerSince,
            'limit' => $limit,
            'offset' => $offset,
        ], [
            'reader_since' => Types::DATETIME_IMMUTABLE,
            'limit' => ParameterType::INTEGER,
            'offset' => ParameterType::INTEGER,
        ]);

        return array_map(static fn(array $row): array => [
            'key' => $row['record_key'],
            'title' => $row['title'],
            'url' => $row['url'],
            'site_url' => $row['site_url'],
            'readers' => $row['readers'],
            'failure' => FeedFailure::from($row['failure']),
            'cause' => $row['failure_cause'],
            'last_succeeded_at' => null === $row['last_succeeded_at']
                ? null
                : new \DateTimeImmutable($row['last_succeeded_at'], new \DateTimeZone('UTC')),
        ], $rows);
    }
}
