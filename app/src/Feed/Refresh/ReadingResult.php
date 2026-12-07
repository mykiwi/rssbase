<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Entity\Feed;
use App\Feed\ReadingFailure;
use App\Repository\FeedReadingRepository;

/**
 * What a reading leaves on a feed: its state, then the articles it found. The hourly readings and the opening of an
 * imported feed apply it the same way. Each reading counts in the history of the readings of the feed, and in the
 * metric "feed.reading" of Sentry, by its result.
 */
final readonly class ReadingResult
{
    public function __construct(
        private ArticleRecorder $recorder,
        private FeedReadingRepository $readings,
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

            return;
        }

        // The state first: the icon of the site, which the recorder asks for, is searched on the site the feed names.
        $feed->succeeded($reading->document->kept, $reading->feed, $reading->document->validators, $now);

        if (null !== $reading->feed) {
            $this->recorder->record($feed, $reading->feed, $now);
        }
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
