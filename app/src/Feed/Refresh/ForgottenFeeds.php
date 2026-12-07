<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Article\ArticleBodies;
use App\Repository\FeedRepository;
use App\Repository\OpmlImportRepository;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Erases the feeds that an account followed in private once nobody follows them, after an unsubscription or 30 days
 * of absence, with their articles and their contents: their address may hold a secret, and their articles are no
 * public content of a site anymore. A feed that only public subscriptions ever followed keeps its history. A feed that
 * a line of an import still has to write is spared, and so is a feed that an old address of an account names
 * (App\Entity\MovedFeed), on either side: the memos of an account absent for 30 days stay until its next visit, and
 * the private feeds that they name stay with them. The reviews of imports that their account left for a day go too,
 * for the same secrets.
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

    /**
     * Hours after which a review that its account did not validate is removed.
     */
    private const int ABANDONED_REVIEW_HOURS = 24;

    public function __construct(
        private FeedRepository $feeds,
        private ArticleBodies $bodies,
        private Connection $connection,
        private OpmlImportRepository $imports,
        private ClockInterface $clock,
    ) {}

    public function erase(): void
    {
        $this->connection->transactional(function (): void {
            foreach ($this->feeds->eraseForgotten(self::BATCH) as $feedKey) {
                $this->bodies->forget($feedKey);
            }
        });

        $this->imports->removeReviewsBefore($this->clock->now()->modify(\sprintf(
            '-%d hours',
            self::ABANDONED_REVIEW_HOURS,
        )));
    }
}
