<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Article\ArticleBodies;
use App\Repository\FeedRepository;
use Doctrine\DBAL\Connection;

/**
 * Erases the feeds that an account followed in private once nobody follows them, after an unsubscription or 30 days
 * of absence, with their articles and their contents: their address may hold a secret, and their articles are no
 * public content of a site anymore. A feed that only public subscriptions ever followed keeps its history.
 *
 * The files go in the transaction that erases the rows: when the transaction fails, the rows come back without their
 * contents, and the next beat erases them again.
 */
final readonly class ForgottenFeeds
{
    /**
     * Feeds erased by a beat at most.
     */
    private const int BATCH = 200;

    public function __construct(
        private FeedRepository $feeds,
        private ArticleBodies $bodies,
        private Connection $connection,
    ) {}

    public function erase(): void
    {
        $this->connection->transactional(function (): void {
            foreach ($this->feeds->eraseForgotten(self::BATCH) as $feedKey) {
                $this->bodies->forget($feedKey);
            }
        });
    }
}
