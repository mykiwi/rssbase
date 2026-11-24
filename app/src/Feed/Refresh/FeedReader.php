<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\AtProto\Deadline;
use App\Entity\Feed;
use App\Feed\Exception\FeedNotFound;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\FeedDocument;
use App\Feed\FeedFailure;
use App\Feed\FeedFetcher;
use Psr\Clock\ClockInterface;

/**
 * Reads a known feed again, conditionally, and tells why it failed.
 */
final readonly class FeedReader
{
    /**
     * Seconds for a reading, its redirections included.
     */
    private const float MAX_DURATION = 15.0;

    public function __construct(
        private FeedFetcher $fetcher,
        private ClockInterface $clock,
    ) {}

    public function read(Feed $feed): Reading|FeedFailure
    {
        $address = $feed->address();
        if (null === $address) {
            return FeedFailure::Unreachable;
        }

        try {
            $document = $this->fetcher->fetch(
                $address,
                Deadline::in(self::MAX_DURATION, $this->clock),
                $feed->validators(),
            );
        } catch (FeedNotFound) {
            return FeedFailure::NotFound;
        } catch (FeedTooLarge) {
            return FeedFailure::Unreadable;
        } catch (FeedUnreachable) {
            return FeedFailure::Unreachable;
        }

        if (!$document->modified) {
            return new Reading($document, feed: null);
        }

        $read = FeedDocument::read($document->content, $document->kept, $document->location);

        return null === $read ? FeedFailure::Unreadable : new Reading($document, $read);
    }
}
