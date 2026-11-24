<?php

declare(strict_types=1);

namespace App\Feed;

use App\AtProto\Deadline;
use App\AtProto\Exception\AnswerTooLarge;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\Exception\NoFeedFound;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Opens an address that a user typed and finds the feed it names: the address of a feed, or of a page that announces
 * feeds. The client refuses private networks and bounds each answer (config/services.yaml).
 */
final readonly class FeedLocator
{
    /**
     * The address kept is the one at the end of the permanent redirections, or the one before the first temporary
     * redirection. They are followed here, one request at a time, so that each address passes the guard of the
     * private networks.
     */
    private const int MAX_REDIRECTS = 5;

    /**
     * Seconds for a whole search, its redirections and the feed that a page announces included: the time limit of the
     * client counts for each request, and a slow site would otherwise hold a worker of FrankenPHP for minutes.
     */
    private const float MAX_DURATION = 15.0;

    private const string ACCEPT = 'application/rss+xml, application/atom+xml, application/xml;q=0.9, text/html;q=0.8';

    public function __construct(
        #[Autowire(service: 'feed.client')]
        private HttpClientInterface $client,
        private ClockInterface $clock = new NativeClock(),
    ) {}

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
        [$kept, $location, $content] = $this->fetch(
            $address ?? throw new FeedUnreachable(\sprintf('"%s" is not an address.', $typed)),
            $deadline,
        );

        $feed = FeedDocument::read($content, $kept, $location);
        if (null !== $feed) {
            return LocatedFeeds::feed($feed);
        }

        $candidates = FeedPage::candidates($content, $location);

        return match (\count($candidates)) {
            0 => throw new NoFeedFound(\sprintf('"%s" announces no feed.', $location)),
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
        return $this->read($address, Deadline::in(self::MAX_DURATION, $this->clock));
    }

    /**
     * The site answers, but not the feed it announces: for the user, the site has no feed to read.
     *
     * @throws FeedTooLarge
     * @throws NoFeedFound
     */
    private function openAnnounced(FeedAddress $address, Deadline $deadline): Feed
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
    private function read(FeedAddress $address, Deadline $deadline): Feed
    {
        [$kept, $location, $content] = $this->fetch($address, $deadline);

        return (
            FeedDocument::read($content, $kept, $location) ?? throw new NoFeedFound(\sprintf(
                '"%s" is not a feed.',
                $location,
            ))
        );
    }

    /**
     * @return array{FeedAddress, FeedAddress, string} the address to keep, the address at the end of the
     *                                                 redirections, and its content
     *
     * @throws FeedTooLarge
     * @throws FeedUnreachable
     */
    private function fetch(FeedAddress $address, Deadline $deadline): array
    {
        $kept = $address;
        $moved = true;

        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; ++$redirects) {
            $left = $deadline->left();
            if ($left <= 0) {
                throw new FeedUnreachable(\sprintf('"%s" took more than %d seconds.', $address, self::MAX_DURATION));
            }

            try {
                $response = $this->client->request('GET', $address->value, [
                    'headers' => ['Accept' => self::ACCEPT],
                    'max_duration' => $left,
                ]);
                $status = $response->getStatusCode();
                $location = $response->getHeaders(throw: false)['location'][0] ?? null;

                if (200 === $status) {
                    return [$kept, $address, $response->getContent()];
                }
            } catch (ExceptionInterface $exception) {
                if ($exception->getPrevious() instanceof AnswerTooLarge) {
                    throw new FeedTooLarge(\sprintf('"%s" is too large.', $address), previous: $exception);
                }

                throw new FeedUnreachable(\sprintf('"%s" does not answer.', $address), previous: $exception);
            }

            $redirection = Redirection::of($status, $location, $address) ?? throw new FeedUnreachable(\sprintf(
                '"%s" answered %d.',
                $address,
                $status,
            ));
            $address = $redirection->to;
            $moved = $moved && $redirection->permanent;
            $kept = $moved ? $address : $kept;
        }

        throw new FeedUnreachable(\sprintf('"%s" redirects more than %d times.', $address, self::MAX_REDIRECTS));
    }
}
