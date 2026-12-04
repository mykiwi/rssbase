<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Entity\Feed;
use App\Feed\FeedFailure;

/**
 * What a reading leaves on a feed: its state, then the articles it found. The hourly readings and the opening of an
 * imported feed apply it the same way.
 */
final readonly class ReadingResult
{
    public function __construct(
        private ArticleRecorder $recorder,
    ) {}

    public function apply(Feed $feed, Reading|FeedFailure $reading, \DateTimeImmutable $now): void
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
