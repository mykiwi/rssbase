<?php

declare(strict_types=1);

namespace App\Feed\Announced;

/**
 * Look for the feeds that the pages of the articles of a feed in the category "aggregator" announce
 * (SearchAnnouncedFeedsHandler).
 */
final readonly class SearchAnnouncedFeeds
{
    public function __construct(
        public int $feedId,
    ) {}
}
