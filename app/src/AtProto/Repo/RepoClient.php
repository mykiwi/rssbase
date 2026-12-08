<?php

declare(strict_types=1);

namespace App\AtProto\Repo;

use App\AtProto\HttpsUrl;
use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Identity\Pds;
use App\AtProto\JsonObject;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Xrpc\AuthorizedXrpc;
use App\AtProto\Xrpc\PdsAccess;
use App\AtProto\Xrpc\XrpcCall;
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
     * The most that applyWrites accepts in the reference PDS ("Too many writes. Max: 200").
     */
    public const int MAX_WRITES = 200;

    private const string APPLY_WRITES = 'com.atproto.repo.applyWrites';

    public function __construct(
        #[Autowire(service: 'atproto.client')]
        private HttpClientInterface $client,
        private AuthorizedXrpc $xrpc,
        private ClockInterface $clock = new NativeClock(),
    ) {}

    /**
     * @return list<Record> the records of the collection, following the cursors
     *
     * @throws ProviderUnreachable
     */
    public function listRecords(Pds $pds, Did $did, string $collection): array
    {
        return new RecordPages($this->clock)->read(
            \sprintf('The list of "%s" at "%s"', $collection, $pds),
            fn(?string $cursor, float $left): JsonObject => $this->listPage(
                $pds,
                $did,
                $collection,
                ['limit' => RecordPages::PAGE_SIZE, 'cursor' => $cursor],
                $left,
            ),
            static fn(JsonObject $answer): ?Record => Record::fromAnswer($answer, $did, $collection),
        );
    }

    /**
     * The revision of the last commit of the repository, which changes with each write: null when the PDS does not
     * give it.
     *
     * @see https://docs.bsky.app/docs/api/com-atproto-sync-get-latest-commit
     *
     * @throws ProviderUnreachable
     */
    public function revision(Pds $pds, Did $did): ?string
    {
        [$status, $answer] = $this->get($pds->url('/xrpc/com.atproto.sync.getLatestCommit'), ['did' => $did->value]);
        $revision = $answer->string('rev');

        return 200 === $status && null !== $revision && '' !== $revision ? $revision : null;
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
     * Applies the writes in one commit, in the repository of the account of the tokens: all of them, or none. The
     * access keeps the last nonce of the PDS.
     *
     * @param non-empty-list<Write> $writes at most MAX_WRITES
     *
     * @throws WriteRefused        when the PDS refuses the access token
     * @throws ProviderUnreachable when the PDS does not answer, or does not apply the writes
     */
    public function applyWrites(PdsAccess $access, array $writes): void
    {
        if (\count($writes) > self::MAX_WRITES) {
            throw new \LogicException(\sprintf('A PDS applies %d writes at once at most.', self::MAX_WRITES));
        }

        $answer = $this->xrpc->send($access, XrpcCall::procedure(nsid: self::APPLY_WRITES, body: [
            'repo' => $access->tokens->did->value,
            'writes' => array_map(static fn(Write $write): array => $write->operation(self::APPLY_WRITES), $writes),
        ]));

        if ($answer->succeeded()) {
            return;
        }

        if ($answer->refusesAccess()) {
            throw new WriteRefused(\sprintf(
                '"%s" refused the write: %s.',
                $access->pds,
                $answer->error() ?? $answer->status,
            ));
        }

        throw new ProviderUnreachable(\sprintf('"%s" answered %d to the write.', $access->pds, $answer->status));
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
}
