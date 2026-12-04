<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * What an address leads to: a feed ready to follow, with the document it came in, or the feeds a page announces, for
 * the user to choose from.
 */
final readonly class LocatedFeeds
{
    /**
     * @param list<FeedCandidate> $candidates
     */
    private function __construct(
        public ?Feed $feed,
        public ?FetchedDocument $document,
        public array $candidates,
    ) {}

    public static function feed(OpenedFeed $opened): self
    {
        return new self($opened->feed, $opened->document, candidates: []);
    }

    /**
     * @param list<FeedCandidate> $candidates at least two
     */
    public static function candidates(array $candidates): self
    {
        return new self(feed: null, document: null, candidates: $candidates);
    }
}
