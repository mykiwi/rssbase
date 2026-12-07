<?php

declare(strict_types=1);

namespace App\Feed;

use App\AtProto\Deadline;
use App\AtProto\Exception\AnswerTooLarge;
use App\Feed\Exception\FeedNotFound;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Fetches the document of an address. The client refuses private networks and bounds each answer
 * (config/services.yaml). The redirections are followed here, one request at a time, so that each address passes the
 * guard of the private networks.
 */
final readonly class FeedFetcher
{
    private const int MAX_REDIRECTS = 5;

    private const string ACCEPT = 'application/rss+xml, application/atom+xml, application/xml;q=0.9, text/html;q=0.8';

    private const array GONE = [404, 410];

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
        $kept = $address;
        $moved = true;

        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; ++$redirects) {
            $answer = $this->request($address, $kept, $deadline, $validators);
            if ($answer instanceof FetchedDocument) {
                return $answer;
            }

            $address = $answer->to;
            $moved = $moved && $answer->permanent;
            $kept = $moved ? $address : $kept;
        }

        throw new FeedUnreachable(
            \sprintf('"%s" redirects more than %d times.', $address, self::MAX_REDIRECTS),
            FailureCause::Redirects,
        );
    }

    /**
     * @throws FeedNotFound
     * @throws FeedTooLarge
     * @throws FeedUnreachable
     */
    private function request(
        FeedAddress $address,
        FeedAddress $kept,
        Deadline $deadline,
        Validators $validators,
    ): FetchedDocument|Redirection {
        $left = $deadline->left();
        if ($left <= 0) {
            throw new FeedUnreachable(\sprintf('"%s" took too long.', $address), FailureCause::Timeout);
        }

        try {
            $response = $this->client->request('GET', $address->value, [
                'headers' => ['Accept' => self::ACCEPT, ...$validators->headers()],
                'max_duration' => $left,
            ]);
            $status = $response->getStatusCode();
            $headers = $response->getHeaders(throw: false);

            if (200 === $status) {
                return new FetchedDocument(
                    $kept,
                    $address,
                    $response->getContent(),
                    new Validators($headers['etag'][0] ?? null, $headers['last-modified'][0] ?? null),
                );
            }
        } catch (ExceptionInterface $exception) {
            if ($exception->getPrevious() instanceof AnswerTooLarge) {
                throw new FeedTooLarge(\sprintf('"%s" is too large.', $address), previous: $exception);
            }

            throw new FeedUnreachable(
                \sprintf('"%s" does not answer.', $address),
                FailureCause::ofTransport($exception->getMessage()),
                $exception,
            );
        }

        if (304 === $status && !$validators->none()) {
            return new FetchedDocument($kept, $address, content: '', validators: $validators, modified: false);
        }

        if (\in_array($status, self::GONE, strict: true)) {
            throw new FeedNotFound(\sprintf('"%s" answered %d.', $address, $status), $status);
        }

        return (
            Redirection::of($status, $headers['location'][0] ?? null, $address) ?? throw new FeedUnreachable(
                \sprintf('"%s" answered %d.', $address, $status),
                $status,
            )
        );
    }
}
