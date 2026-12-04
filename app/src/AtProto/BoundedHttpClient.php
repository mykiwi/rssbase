<?php

declare(strict_types=1);

namespace App\AtProto;

use App\AtProto\Exception\AnswerTooLarge;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

/**
 * Limits what a request to the network may cost: its time, its redirections and the size of its answer.
 * The addresses come from what visitors type.
 *
 * The limits are set on each request, not in the configuration of the client: NoPrivateNetworkHttpClient
 * replaces the configured options with its own defaults, and follows redirections itself. A request may
 * ask for shorter time limits, never for longer ones.
 */
final readonly class BoundedHttpClient implements HttpClientInterface
{
    /**
     * Seconds without receiving anything, then seconds for the whole request.
     */
    private const float IDLE_TIMEOUT = 5.0;
    private const float MAX_DURATION = 10.0;

    /**
     * @param int    $maxBytes the largest answer read: DID documents, server metadata, profile records and token
     *                         answers are a few kilobytes
     * @param string $name     the client that counts each request in the metric "http.client.request" of Sentry
     */
    public function __construct(
        private HttpClientInterface $client,
        private int $maxBytes = 256 * 1024,
        private string $name = 'atproto',
    ) {}

    #[\Override]
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        // The documents of the network are read where they are, unless the specification of one allows
        // it to move: a request then says how far it follows.
        $options['max_redirects'] ??= 0;
        $options['timeout'] = self::shorter($options['timeout'] ?? null, self::IDLE_TIMEOUT);
        $options['max_duration'] = self::shorter($options['max_duration'] ?? null, self::MAX_DURATION);
        $maxBytes = $this->maxBytes;
        $options['on_progress'] = static function (int $downloaded, int $expected) use ($maxBytes): void {
            if (max($downloaded, $expected) > $maxBytes) {
                throw new AnswerTooLarge(\sprintf('The answer is larger than %d bytes.', $maxBytes));
            }
        };

        \Sentry\traceMetrics()->count('http.client.request', value: 1, attributes: ['client' => $this->name]);

        return $this->client->request($method, $url, $options);
    }

    /**
     * Zero or less would mean no limit at all to HttpClient.
     */
    private static function shorter(mixed $requested, float $limit): float
    {
        if (!\is_int($requested) && !\is_float($requested) || $requested <= 0) {
            return $limit;
        }

        return min((float) $requested, $limit);
    }

    #[\Override]
    public function stream(iterable|ResponseInterface $responses, ?float $timeout = null): ResponseStreamInterface
    {
        return $this->client->stream($responses, $timeout);
    }

    #[\Override]
    public function withOptions(array $options): static
    {
        return new self($this->client->withOptions($options), $this->maxBytes, $this->name);
    }
}
