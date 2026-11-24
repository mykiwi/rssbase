<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * What an address leads to: a feed ready to follow, or the feeds a page announces, for the user to choose from.
 */
final readonly class LocatedFeeds
{
    /**
     * @param list<FeedCandidate> $candidates
     */
    private function __construct(
        public ?Feed $feed,
        public array $candidates,
    ) {}

    public static function feed(Feed $feed): self
    {
        return new self($feed, candidates: []);
    }

    /**
     * @param list<FeedCandidate> $candidates at least two
     */
    public static function candidates(array $candidates): self
    {
        return new self(feed: null, candidates: $candidates);
    }
}
