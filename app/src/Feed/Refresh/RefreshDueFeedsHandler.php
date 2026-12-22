<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Repository\AccountFeedRepository;
use App\Repository\AccountFeedSuggestions;
use App\Repository\FeedRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Puts in the queue the feeds whose reading is due and that an account came back to read in the last 30 days,
 * removes from the index the accounts that have not come back since, and erases the categories suggested more than 30
 * days ago and the private feeds that nobody follows.
 */
#[AsMessageHandler]
final readonly class RefreshDueFeedsHandler
{
    /**
     * Days after which an account that has not come back no longer has its feeds read.
     */
    public const int ABSENCE_DAYS = 30;

    /**
     * Feeds taken by a beat at most: a worker reads them one by one, in 15 seconds at most each.
     */
    private const int BATCH = 200;

    // What a beat cleans, the readings it asks for and the time.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        private FeedRepository $feeds,
        private AccountFeedRepository $index,
        private AccountFeedSuggestions $suggestions,
        private Readings $readings,
        private ForgottenFeeds $forgotten,
        private ClockInterface $clock,
    ) {}

    public function __invoke(RefreshDueFeeds $beat): void
    {
        $now = $this->clock->now();
        $since = $now->modify(\sprintf('-%d days', self::ABSENCE_DAYS));

        $this->index->removeAbsentSince($since);
        $this->suggestions->eraseOutdated($now);
        $this->forgotten->erase();
        $this->readings->hourly($this->feeds->takeDue($now, $since, self::BATCH));
    }
}
