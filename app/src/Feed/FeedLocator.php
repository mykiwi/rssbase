<?php

declare(strict_types=1);

namespace App\Feed;

use App\Feed\Exception\FeedUnreachable;
use App\Feed\Exception\NoFeedFound;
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
     * A feed that moved leaves redirections behind: the address kept is the one at their end. They are followed here,
     * one request at a time, so that each address passes the guard of the private networks.
     */
    private const int MAX_REDIRECTS = 5;

    private const string ACCEPT = 'application/rss+xml, application/atom+xml, application/xml;q=0.9, text/html;q=0.8';

    public function __construct(
        #[Autowire(service: 'feed.client')]
        private HttpClientInterface $client,
    ) {}

    /**
     * The spaces around the address are ignored, and an address without a scheme gets https.
     *
     * @throws FeedUnreachable
     * @throws NoFeedFound
     */
    public function locate(string $typed): LocatedFeeds
    {
        $typed = trim($typed);
        $address = FeedAddress::tryFrom(
            1 === preg_match('~^[a-z][a-z0-9+.-]*://~i', $typed) ? $typed : "https://{$typed}",
        );
        [$final, $content] = $this->fetch(
            $address ?? throw new FeedUnreachable(\sprintf('"%s" is not an address.', $typed)),
        );

        $feed = FeedDocument::read($content, $final);
        if (null !== $feed) {
            return LocatedFeeds::feed($feed);
        }

        $candidates = FeedPage::candidates($content, $final);

        return match (\count($candidates)) {
            0 => throw new NoFeedFound(\sprintf('"%s" announces no feed.', $final)),
            1 => LocatedFeeds::feed($this->openAnnounced($candidates[0]->address)),
            default => LocatedFeeds::candidates($candidates),
        };
    }

    /**
     * A feed that a page announced is opened before it is followed: the page could name anything.
     *
     * @throws FeedUnreachable
     * @throws NoFeedFound
     */
    public function open(FeedAddress $address): Feed
    {
        [$final, $content] = $this->fetch($address);

        return FeedDocument::read($content, $final) ?? throw new NoFeedFound(\sprintf('"%s" is not a feed.', $final));
    }

    /**
     * The site answers, but not the feed it announces: for the user, the site has no feed to read.
     *
     * @throws NoFeedFound
     */
    private function openAnnounced(FeedAddress $address): Feed
    {
        try {
            return $this->open($address);
        } catch (FeedUnreachable $exception) {
            throw new NoFeedFound(\sprintf('The announced feed "%s" does not answer.', $address), previous: $exception);
        }
    }

    /**
     * @return array{FeedAddress, string} the address at the end of the redirections, and its content
     *
     * @throws FeedUnreachable
     */
    private function fetch(FeedAddress $address): array
    {
        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; ++$redirects) {
            try {
                $response = $this->client->request('GET', $address->value, ['headers' => ['Accept' => self::ACCEPT]]);
                $status = $response->getStatusCode();
                $location = $response->getHeaders(throw: false)['location'][0] ?? null;

                if (200 === $status) {
                    return [$address, $response->getContent()];
                }
            } catch (ExceptionInterface $exception) {
                throw new FeedUnreachable(\sprintf('"%s" does not answer.', $address), previous: $exception);
            }

            $next =
                $status >= 300 && $status < 400 && null !== $location ? WebAddress::resolve($location, $address) : null;
            $address = FeedAddress::tryFrom($next ?? '') ?? throw new FeedUnreachable(\sprintf(
                '"%s" answered %d.',
                $address,
                $status,
            ));
        }

        throw new FeedUnreachable(\sprintf('"%s" redirects more than %d times.', $address, self::MAX_REDIRECTS));
    }
}
