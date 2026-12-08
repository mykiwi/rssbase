<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\AtProto\Deadline;
use App\Entity\Feed;
use App\Feed\Exception\FeedNotFound;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\FailureCause;
use App\Feed\FeedDocument;
use App\Feed\FeedFailure;
use App\Feed\FeedFetcher;
use App\Feed\FetchedDocument;
use App\Feed\ReadingFailure;
use Psr\Clock\ClockInterface;

/**
 * Reads known feeds again, conditionally, several at once, and tells why each one failed.
 */
final readonly class FeedReader
{
    /**
     * Seconds for a reading, its redirections included.
     */
    private const float MAX_DURATION = 15.0;

    /**
     * Feeds read at the same time. A reading waits for the network most of its time: the worker writes what a reading
     * found while the requests of the others wait. Six, the connections that curl opens to a host at most: a request
     * that waits for one of them spends its max_duration waiting, and several feeds of a slow site would time out.
     */
    private const int CONCURRENCY = 6;

    public function __construct(
        private FeedFetcher $fetcher,
        private ClockInterface $clock,
    ) {}

    /**
     * @param list<Feed> $feeds
     *
     * @return \Generator<Feed, Reading|ReadingFailure> each reading, as soon as it ends
     */
    public function readEach(array $feeds): \Generator
    {
        $documents = [];
        foreach ($feeds as $index => $feed) {
            $address = $feed->address();
            if (null === $address) {
                yield $feed => new ReadingFailure(FeedFailure::Unreachable, FailureCause::InvalidAddress);

                continue;
            }

            $documents[$index] = [$address, $feed->validators()];
        }

        $fetched = $this->fetcher->fetchEach(
            $documents,
            fn(): Deadline => Deadline::in(self::MAX_DURATION, $this->clock),
            self::CONCURRENCY,
        );
        foreach ($fetched as $index => $document) {
            yield $feeds[$index] => $document instanceof FetchedDocument
                ? self::reading($document)
                : self::failure($document);
        }
    }

    private static function reading(FetchedDocument $document): Reading|ReadingFailure
    {
        if (!$document->modified) {
            return new Reading($document, feed: null);
        }

        $read = FeedDocument::read($document->content, $document->kept, $document->location);

        return null === $read
            ? new ReadingFailure(FeedFailure::Unreadable, FailureCause::NotAFeed)
            : new Reading($document, $read);
    }

    private static function failure(FeedNotFound|FeedTooLarge|FeedUnreachable $failure): ReadingFailure
    {
        return match (true) {
            $failure instanceof FeedNotFound => new ReadingFailure(FeedFailure::NotFound, $failure->status),
            $failure instanceof FeedTooLarge => new ReadingFailure(FeedFailure::Unreadable, FailureCause::TooLarge),
            default => new ReadingFailure(FeedFailure::Unreachable, $failure->cause),
        };
    }
}
