<?php

declare(strict_types=1);

namespace App\Feed;

use App\AtProto\Deadline;
use App\Feed\Exception\FeedNotFound;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\Exception\NoFeedFound;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Opens an address that a user typed and finds the feed it names: the address of a feed, or of a page that announces
 * feeds. The client refuses private networks and bounds each answer (config/services.yaml).
 */
final readonly class FeedLocator
{
    /**
     * Seconds for a whole search, its redirections and the feed that a page announces included: the time limit of the
     * client counts for each request, and a slow site would otherwise hold a worker of FrankenPHP for minutes.
     */
    private const float MAX_DURATION = 15.0;

    private FeedFetcher $fetcher;

    public function __construct(
        #[Autowire(service: 'feed.client')]
        HttpClientInterface $client,
        private ClockInterface $clock = new NativeClock(),
    ) {
        $this->fetcher = new FeedFetcher($client);
    }

    /**
     * The spaces around the address are ignored, invisible ones that a copy brings along included, and an address
     * without a scheme gets https.
     *
     * @throws FeedTooLarge
     * @throws FeedUnreachable
     * @throws NoFeedFound
     */
    public function locate(string $typed): LocatedFeeds
    {
        $deadline = Deadline::in(self::MAX_DURATION, $this->clock);
        $typed = preg_replace('/^[\s\p{Z}\p{Cf}]+|[\s\p{Z}\p{Cf}]+$/u', replacement: '', subject: $typed) ?? $typed;
        $address = FeedAddress::tryFrom(
            1 === preg_match('~^[a-z][a-z0-9+.-]*://~i', $typed) ? $typed : "https://{$typed}",
        );
        $document = $this->fetch(
            $address ?? throw new FeedUnreachable(
                \sprintf('"%s" is not an address.', $typed),
                FailureCause::InvalidAddress,
            ),
            $deadline,
        );

        $feed = FeedDocument::read($document->content, $document->kept, $document->location);
        if (null !== $feed) {
            return LocatedFeeds::feed(new OpenedFeed($feed, $document));
        }

        $candidates = FeedPage::candidates($document->content, $document->location);

        return match (\count($candidates)) {
            0 => throw new NoFeedFound(\sprintf('"%s" announces no feed.', $document->location)),
            1 => LocatedFeeds::feed($this->openAnnounced($candidates[0]->address, $deadline)),
            default => LocatedFeeds::candidates($candidates),
        };
    }

    /**
     * A feed that a page announced is opened before it is followed: the page could name anything.
     *
     * @throws FeedTooLarge
     * @throws FeedUnreachable
     * @throws NoFeedFound
     */
    public function open(FeedAddress $address): Feed
    {
        return $this->read($address, Deadline::in(self::MAX_DURATION, $this->clock))->feed;
    }

    /**
     * The site answers, but not the feed it announces: for the user, the site has no feed to read.
     *
     * @throws FeedTooLarge
     * @throws NoFeedFound
     */
    private function openAnnounced(FeedAddress $address, Deadline $deadline): OpenedFeed
    {
        try {
            return $this->read($address, $deadline);
        } catch (FeedUnreachable $exception) {
            throw new NoFeedFound(\sprintf('The announced feed "%s" does not answer.', $address), previous: $exception);
        }
    }

    /**
     * @throws FeedTooLarge
     * @throws FeedUnreachable
     * @throws NoFeedFound
     */
    private function read(FeedAddress $address, Deadline $deadline): OpenedFeed
    {
        $document = $this->fetch($address, $deadline);
        $feed = FeedDocument::read(
            $document->content,
            $document->kept,
            $document->location,
        ) ?? throw new NoFeedFound(\sprintf('"%s" is not a feed.', $document->location));

        return new OpenedFeed($feed, $document);
    }

    /**
     * For a user who types an address, a site that answers 404 does not answer.
     *
     * @throws FeedTooLarge
     * @throws FeedUnreachable
     */
    private function fetch(FeedAddress $address, Deadline $deadline): FetchedDocument
    {
        try {
            return $this->fetcher->fetch($address, $deadline);
        } catch (FeedNotFound $exception) {
            throw new FeedUnreachable($exception->getMessage(), $exception->status, $exception);
        }
    }
}
