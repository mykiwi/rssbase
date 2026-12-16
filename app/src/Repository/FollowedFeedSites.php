<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use Doctrine\DBAL\Connection;

/**
 * The feeds of the index of an account, with the addresses of their sites, for the button "Subscribe" of the lines
 * (App\Subscription\SiteProposals): its public and its private subscriptions.
 */
final readonly class FollowedFeedSites
{
    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @return list<array{record_key: string, url: string, site_url: ?string}>
     */
    public function of(Did $did): array
    {
        /** @var list<array{record_key: string, url: string, site_url: ?string}> */
        return $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT feed.record_key, feed.url, feed.site_url
                FROM account
                JOIN account_feed ON account_feed.account_id = account.account_id
                JOIN feed ON feed.feed_id = account_feed.feed_id
                WHERE account.did = :did
                SQL,
            ['did' => $did->value],
        );
    }
}
