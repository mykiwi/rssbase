<?php

declare(strict_types=1);

namespace App\AtProto\Repo;

use App\AtProto\Deadline;
use App\AtProto\HttpsUrl;
use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Identity\Pds;
use App\AtProto\JsonObject;
use App\AtProto\OAuth\TokenSet;
use App\AtProto\Repo\Exception\WriteRefused;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads and writes the records of a repository on its PDS. The reads are anonymous: the collections that RssBase
 * reads are public. A write carries the access token of the account, a DPoP proof bound to it, and the nonce of the
 * PDS, which is not the nonce of the authorization server.
 *
 * @see https://atproto.com/specs/oauth#requests-to-resource-servers
 */
final readonly class RepoClient
{
    /**
     * The most that listRecords returns at once.
     */
    private const int PAGE_SIZE = 100;

    /**
     * A PDS could give cursors without end: the reading stops after 10,000 records.
     */
    private const int MAX_PAGES = 100;

    /**
     * Seconds for all the pages of a list: the PDS is the server that an account names, and "Subscriptions" reads the list
     * at each render.
     */
    private const float MAX_LISTING_DURATION = 20.0;

    /**
     * The most that applyWrites accepts in the reference PDS ("Too many writes. Max: 200").
     */
    public const int MAX_WRITES = 200;

    private const string APPLY_WRITES = 'com.atproto.repo.applyWrites';

    public function __construct(
        #[Autowire(service: 'atproto.client')]
        private HttpClientInterface $client,
        private ClockInterface $clock = new NativeClock(),
    ) {}

    /**
     * @return list<Record> the records of the collection, following the cursors
     *
     * @throws ProviderUnreachable
     */
    public function listRecords(Pds $pds, Did $did, string $collection): array
    {
        $records = [];
        $cursor = null;
        $pages = 0;
        $deadline = Deadline::in(self::MAX_LISTING_DURATION, $this->clock);

        do {
            $left = $deadline->left();
            if ($left <= 0) {
                throw new ProviderUnreachable(\sprintf(
                    '"%s" took more than %d seconds to list "%s".',
                    $pds,
                    self::MAX_LISTING_DURATION,
                    $collection,
                ));
            }

            $page = $this->listPage($pds, $did, $collection, ['limit' => self::PAGE_SIZE, 'cursor' => $cursor], $left);
            $listed = $page->objects('records');
            foreach ($listed as $answer) {
                $record = Record::fromAnswer($answer, $did, $collection);
                if (null !== $record) {
                    $records[] = $record;
                }
            }

            $cursor = $page->string('cursor');
        } while (null !== $cursor && [] !== $listed && ++$pages < self::MAX_PAGES);

        return $records;
    }

    /**
     * @throws ProviderUnreachable
     */
    public function hasRecords(Pds $pds, Did $did, string $collection): bool
    {
        return [] !== $this->listPage($pds, $did, $collection, ['limit' => 1])->objects('records');
    }

    /**
     * @throws ProviderUnreachable
     */
    public function getRecord(Pds $pds, Did $did, string $collection, string $key): ?Record
    {
        $url = $pds->url('/xrpc/com.atproto.repo.getRecord');
        [$status, $answer] = $this->get($url, ['repo' => $did->value, 'collection' => $collection, 'rkey' => $key]);

        if ('RecordNotFound' === $answer->string('error')) {
            return null;
        }

        if (200 !== $status) {
            throw new ProviderUnreachable(\sprintf('"%s" answered %d.', $url, $status));
        }

        return Record::fromAnswer($answer, $did, $collection);
    }

    /**
     * Applies the writes in one commit, in the repository of the account of the tokens: all of them, or none.
     *
     * @param non-empty-list<Write> $writes at most MAX_WRITES
     * @param ?string               $nonce  the last nonce the PDS gave, or null when there is none yet
     *
     * @return ?string the last nonce the PDS gave, for the next write
     *
     * @throws WriteRefused        when the PDS refuses the access token
     * @throws ProviderUnreachable when the PDS does not answer, or does not apply the writes
     */
    public function applyWrites(Pds $pds, TokenSet $tokens, array $writes, ?string $nonce): ?string
    {
        if (\count($writes) > self::MAX_WRITES) {
            throw new \LogicException(\sprintf('A PDS applies %d writes at once at most.', self::MAX_WRITES));
        }

        $url = $pds->url('/xrpc/' . self::APPLY_WRITES);
        $body = [
            'repo' => $tokens->did->value,
            'writes' => array_map(static fn(Write $write): array => $write->operation(self::APPLY_WRITES), $writes),
        ];

        $answer = $this->post($url, $tokens, $body, $nonce);
        if ($answer->asksForNonce() && $answer->nonce !== $nonce) {
            $answer = $this->post($url, $tokens, $body, $answer->nonce);
        }

        return $answer->nonceOrFail($url);
    }

    /**
     * @param array<string, int|string|null> $query
     *
     * @throws ProviderUnreachable
     */
    private function listPage(
        Pds $pds,
        Did $did,
        string $collection,
        array $query,
        ?float $maxDuration = null,
    ): JsonObject {
        $url = $pds->url('/xrpc/com.atproto.repo.listRecords');
        [$status, $answer] = $this->get(
            $url,
            ['repo' => $did->value, 'collection' => $collection, ...$query],
            $maxDuration,
        );

        return 200 === $status ? $answer : throw new ProviderUnreachable(\sprintf('"%s" answered %d.', $url, $status));
    }

    /**
     * @param array<string, int|string|null> $query
     * @param ?float                         $maxDuration the seconds that the request may take, below the limit of the client
     *
     * @return array{int, JsonObject}
     *
     * @throws ProviderUnreachable
     */
    private function get(HttpsUrl $url, array $query, ?float $maxDuration = null): array
    {
        try {
            $response = $this->client->request('GET', $url->value, [
                'query' => array_filter($query, static fn(int|string|null $value): bool => null !== $value),
                ...(null === $maxDuration ? [] : ['max_duration' => $maxDuration]),
            ]);

            return [$response->getStatusCode(), new JsonObject($response->toArray(throw: false))];
        } catch (ExceptionInterface $exception) {
            throw new ProviderUnreachable(\sprintf('"%s" does not answer.', $url), previous: $exception);
        }
    }

    /**
     * @param array<string, mixed> $body
     *
     * @throws ProviderUnreachable
     */
    private function post(HttpsUrl $url, TokenSet $tokens, array $body, ?string $nonce): PdsAnswer
    {
        try {
            $response = $this->client->request('POST', $url->value, [
                'json' => $body,
                'headers' => [
                    'Authorization' => 'DPoP ' . $tokens->accessToken(),
                    'DPoP' => $tokens->dpopKey->resourceProof('POST', $url, $tokens->accessToken(), $nonce),
                ],
            ]);

            return PdsAnswer::of($response, $nonce);
        } catch (ExceptionInterface $exception) {
            throw new ProviderUnreachable(\sprintf('"%s" does not answer.', $url), previous: $exception);
        }
    }
}
