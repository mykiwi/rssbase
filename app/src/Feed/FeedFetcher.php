<?php

declare(strict_types=1);

namespace App\Feed;

use App\AtProto\Deadline;
use App\Feed\Exception\FeedNotFound;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Fetches the document of an address, or the documents of several addresses at once. The client refuses private
 * networks and bounds each answer (config/services.yaml). The redirections are followed here, one request at a time
 * for each document, so that each address passes the guard of the private networks.
 */
final readonly class FeedFetcher
{
    public function __construct(
        #[Autowire(service: 'feed.client')]
        private HttpClientInterface $client,
    ) {}

    /**
     * @param Validators $validators of the previous answer, which make the request conditional
     *
     * @throws FeedNotFound
     * @throws FeedTooLarge
     * @throws FeedUnreachable
     */
    public function fetch(
        FeedAddress $address,
        Deadline $deadline,
        Validators $validators = new Validators(),
    ): FetchedDocument {
        /** @var FetchedDocument|FeedNotFound|FeedTooLarge|FeedUnreachable $fetched one document, one outcome */
        $fetched = $this->fetchEach([[$address, $validators]], static fn(): Deadline => $deadline, 1)->current();

        return $fetched instanceof FetchedDocument ? $fetched : throw $fetched;
    }

    /**
     * Fetches several documents at once: their requests, $concurrency at most, wait for the network together, and each
     * document comes back with its key as soon as it ends. Each document has a deadline of its own, from its first
     * request.
     *
     * @template K
     *
     * @param iterable<K, array{FeedAddress, Validators}> $documents
     * @param \Closure(): Deadline                        $deadline
     *
     * @return \Generator<K, FetchedDocument|FeedNotFound|FeedTooLarge|FeedUnreachable>
     */
    public function fetchEach(iterable $documents, \Closure $deadline, int $concurrency): \Generator
    {
        /** @var \SplObjectStorage<ResponseInterface, array{K, Fetch}> $running */
        $running = new \SplObjectStorage();

        try {
            foreach ($documents as $key => [$address, $validators]) {
                $failure = $this->start($running, $key, new Fetch($address, $validators, $deadline()));
                if (null !== $failure) {
                    yield $key => $failure;
                }

                yield from $this->drain($running, below: $concurrency);
            }

            yield from $this->drain($running, below: 1);
        } finally {
            // A caller that stops early leaves requests that nobody reads.
            foreach ($running as $response) {
                $response->cancel();
            }
        }
    }

    /**
     * Waits for the running requests until fewer than $below of them run, and gives back each document that ends.
     * A document that ends frees a place, unless it starts its next redirection: the stream starts again with the
     * requests that run then.
     *
     * @template K
     *
     * @param \SplObjectStorage<ResponseInterface, array{K, Fetch}> $running
     *
     * @return \Generator<K, FetchedDocument|FeedNotFound|FeedTooLarge|FeedUnreachable>
     */
    private function drain(\SplObjectStorage $running, int $below): \Generator
    {
        while (\count($running) >= $below) {
            foreach ($this->client->stream($running) as $response => $chunk) {
                [$key, $fetch] = $running[$response];
                $outcome = Answer::of($response, $chunk, $fetch);
                if (null === $outcome) {
                    continue;
                }

                unset($running[$response]);
                if ($outcome instanceof Redirection) {
                    $next = $fetch->redirected($outcome);
                    $outcome = $next instanceof Fetch ? $this->start($running, $key, $next) : $next;
                }

                if (null !== $outcome) {
                    yield $key => $outcome;
                }

                break;
            }
        }
    }

    /**
     * @template K
     *
     * @param \SplObjectStorage<ResponseInterface, array{K, Fetch}> $running
     * @param K                                                     $key
     */
    private function start(\SplObjectStorage $running, mixed $key, Fetch $fetch): FeedTooLarge|FeedUnreachable|null
    {
        $request = $fetch->request($this->client);
        if (!$request instanceof ResponseInterface) {
            return $request;
        }

        $running[$request] = [$key, $fetch];

        return null;
    }
}
