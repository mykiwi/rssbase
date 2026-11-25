<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Entity\Feed;
use App\Feed\FeedFailure;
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
        private ArticleRecorder $recorder,
        private AccountHub $accounts,
        private ClockInterface $clock,
    ) {}

    public function __invoke(RefreshFeed $refresh): void
    {
        $feed = $this->feeds->findOneByKey($refresh->feedKey);
        $now = $this->clock->now();

        if (null !== $feed && !$feed->wasReadRecently($now)) {
            $this->apply($feed, $this->reader->read($feed), $now);
            $this->feeds->save($feed);
        }

        $this->feeds->endReading($refresh->feedKey);

        if (null !== $refresh->announceTo) {
            $this->accounts->announce($refresh->announceTo);
        }
    }

    private function apply(Feed $feed, Reading|FeedFailure $reading, \DateTimeImmutable $now): void
    {
        if ($reading instanceof FeedFailure) {
            $feed->failed($reading, $now);

            return;
        }

        // The state first: the icon of the site, which the recorder asks for, is searched on the site the feed names.
        $feed->succeeded($reading->document->kept, $reading->feed, $reading->document->validators, $now);

        if (null !== $reading->feed) {
            $this->recorder->record($feed, $reading->feed, $now);
        }
    }
}
