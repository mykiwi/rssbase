<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Entity\Feed;
use App\Feed\Announced\AnnouncedFeedsSearches;
use App\Feed\NewAddress\SearchFeedAddress;
use App\Feed\ReadingFailure;
use App\Repository\FeedReadingRepository;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Messenger\Monitor\Stamp\DisableMonitoringStamp;

/**
 * What a reading leaves on a feed: its state, then the articles it found, then the targets of all its articles when
 * the feed is behind the rule (ArticleTargets), and the search of the feeds that the pages of its articles announce
 * for a feed in the category "aggregator" (App\Feed\Announced\). The hourly readings and the opening of an imported feed apply it the
 * same way. Each reading counts in the history of the readings of the feed, and in the
 * metric "feed.reading" of Sentry, by its result. A reading that fails after 3 days of failures asks for a search of
 * the new address of the feed, once a week (App\Feed\NewAddress\).
 */
final readonly class ReadingResult
{
    public function __construct(
        private ArticleRecorder $recorder,
        private FeedReadingRepository $readings,
        private ArticleTargets $targets,
        private MessageBusInterface $bus,
        private AnnouncedFeedsSearches $announcedFeeds,
    ) {}

    public function apply(Feed $feed, Reading|ReadingFailure $reading, \DateTimeImmutable $now): void
    {
        \Sentry\traceMetrics()->count('feed.reading', value: 1, attributes: ['result' => self::result($reading)]);
        $feedId = $feed->getId();
        if (null !== $feedId) {
            $this->readings->countReading($feedId, $reading instanceof ReadingFailure ? $reading->failure : null, $now);
        }

        if ($reading instanceof ReadingFailure) {
            $feed->failed($reading, $now);
            if ($feed->needsAddressSearch($now)) {
                $this->bus->dispatch(new SearchFeedAddress($feed->getRecordKey()), [new DisableMonitoringStamp()]);
            }

            return;
        }

        // The state first: the icon of the site, which the recorder asks for, is searched on the site the feed names.
        $feed->succeeded($reading->document->kept, $reading->feed, $reading->document->validators, $now);

        if (null !== $reading->feed) {
            $this->recorder->record($feed, $reading->feed, $now);
        }
    }

    /**
     * After the reading, failed or not, once all the transfers of its batch end: the time of a long catch-up between two
     * readings would count in the duration of the transfers still running, which would time out.
     */
    public function catchUp(Feed $feed): void
    {
        $this->targets->catchUp($feed);
        $this->announcedFeeds->ask($feed);
    }

    private static function result(Reading|ReadingFailure $reading): string
    {
        return match (true) {
            $reading instanceof ReadingFailure => $reading->failure->value,
            null === $reading->feed => 'unchanged',
            default => 'changed',
        };
    }
}
