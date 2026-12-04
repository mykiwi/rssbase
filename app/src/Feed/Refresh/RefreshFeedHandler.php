<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Mercure\AccountHub;
use App\Repository\FeedRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * A reading of a feed, once for all of its readers. A feed read in the last minutes is not read again: the readers
 * who ask for it see what that reading found.
 */
#[AsMessageHandler]
final readonly class RefreshFeedHandler
{
    public function __construct(
        private FeedRepository $feeds,
        private FeedReader $reader,
        private ReadingResult $result,
        private AccountHub $accounts,
        private ClockInterface $clock,
    ) {}

    public function __invoke(RefreshFeed $refresh): void
    {
        $feed = $this->feeds->findOneByKey($refresh->feedKey);
        $now = $this->clock->now();

        if (null !== $feed && !$feed->wasReadRecently($now)) {
            $this->result->apply($feed, $this->reader->read($feed), $now);
            $this->feeds->save($feed);
        }

        $this->feeds->endReading($refresh->feedKey);

        if (null !== $refresh->announceTo) {
            $this->accounts->announce($refresh->announceTo);
        }
    }
}
