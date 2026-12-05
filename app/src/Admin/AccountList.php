<?php

declare(strict_types=1);

namespace App\Admin;

use App\Subscription\Place;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * The accounts of RssBase for /admin/accounts, a page at a time, the newest first, with their public subscriptions as
 * their last visit left the index (App\Repository\AccountFeedRepository::follow). Their private subscriptions are left
 * out.
 */
final readonly class AccountList
{
    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * The accounts before the account $before, or the newest ones.
     *
     * @return list<array{id: int, did: string, handle: string, last_seen_at: ?\DateTimeImmutable}>
     */
    public function page(?int $before, int $limit): array
    {
        /** @var list<array{account_id: int, did: string, handle: string, last_seen_at: ?string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT account_id, did, handle, last_seen_at FROM account
            WHERE account_id < :before
            ORDER BY account_id DESC
            LIMIT :limit
            SQL, [
            'before' => $before ?? \PHP_INT_MAX,
            'limit' => $limit,
        ], ['before' => ParameterType::INTEGER, 'limit' => ParameterType::INTEGER]);

        return array_map(
            static fn(array $row): array => [
                'id' => $row['account_id'],
                'did' => $row['did'],
                'handle' => $row['handle'],
                // Written by Doctrine in the time zone of PHP, without its offset, as it reads it back.
                'last_seen_at' => null === $row['last_seen_at'] ? null : new \DateTimeImmutable($row['last_seen_at']),
            ],
            $rows,
        );
    }

    /**
     * The public subscriptions of these accounts, by account, each in the order of its titles.
     *
     * @param list<int> $accounts
     *
     * @return array<int, list<array{title: string, url: string, site_url: ?string}>>
     */
    public function publicFeedsOf(array $accounts): array
    {
        if ([] === $accounts) {
            return [];
        }

        /** @var list<array{account_id: int, title: string, url: string, site_url: ?string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT account_feed.account_id, COALESCE(account_feed.title, feed.title, feed.url) AS title, feed.url,
                feed.site_url
            FROM account_feed JOIN feed ON feed.feed_id = account_feed.feed_id
            WHERE account_feed.account_id IN (:accounts) AND account_feed.place = :public
            ORDER BY account_feed.account_id, title COLLATE NOCASE
            SQL, [
            'accounts' => $accounts,
            'public' => Place::Repository->value,
        ], ['accounts' => ArrayParameterType::INTEGER]);

        $feeds = [];
        foreach ($rows as $row) {
            $feeds[$row['account_id']][] = [
                'title' => $row['title'],
                'url' => $row['url'],
                'site_url' => $row['site_url'],
            ];
        }

        return $feeds;
    }
}
