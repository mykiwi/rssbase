<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\AtProto\JsonObject;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The repositories of the fake PDS: listRecords, getRecord and getLatestCommit for anyone, applyWrites for the holder
 * of an access token, with a DPoP proof bound to it and the nonce of the PDS. A batch of writes applies in full or not at all,
 * and a creation on an existing key fails it, as in the reference PDS. Its state is static, like the rest of the
 * fake network.
 */
final class FakeRepository
{
    private const string XRPC = FakeAtProtoNetwork::PDS . '/xrpc/com.atproto.repo.';

    private const string LATEST_COMMIT = FakeAtProtoNetwork::PDS . '/xrpc/com.atproto.sync.getLatestCommit';

    /** @var array<string, array<string, array<string, array<array-key, mixed>>>> the records by DID, collection and key */
    private static array $records = [];

    private static int $writes = 0;

    private static ?int $failingWrite = null;

    private static ?int $lostAnswer = null;

    /** @var array<int, \Closure(): void> what another client changes just before a call of applyWrites */
    private static array $changes = [];

    public static function reset(): void
    {
        self::$records = [];
        FakePdsNonce::reset();
        self::$writes = 0;
        self::$failingWrite = null;
        self::$lostAnswer = null;
        self::$changes = [];
    }

    /**
     * @param array<array-key, mixed> $value
     */
    public static function put(string $did, string $collection, string $key, array $value): void
    {
        self::$records[$did][$collection][$key] = $value;
    }

    /**
     * @return array<string, array<array-key, mixed>> the records of the collection by key
     */
    public static function records(string $did, string $collection): array
    {
        return self::$records[$did][$collection] ?? [];
    }

    /**
     * This call of applyWrites, counted from 1 among the calls that pass the checks of the token, fails as a PDS in
     * trouble does.
     */
    public static function failWrite(int $call): void
    {
        self::$failingWrite = $call;
    }

    /**
     * This call of applyWrites, counted as failWrite() counts, applies its writes, but its answer never comes back, as
     * when the connection drops after the commit.
     */
    public static function loseAnswerOf(int $call): void
    {
        self::$lostAnswer = $call;
    }

    /**
     * Another client changes the repository just before this call of applyWrites, counted as failWrite() counts.
     *
     * @param \Closure(): void $change
     */
    public static function beforeWrite(int $call, \Closure $change): void
    {
        self::$changes[$call] = $change;
    }

    public static function handles(string $url): bool
    {
        return str_starts_with($url, self::XRPC) || str_starts_with($url, self::LATEST_COMMIT);
    }

    /**
     * @param array<string, mixed> $options the options of the HTTP request, as the mock client gives them
     */
    public static function handle(string $method, string $url, array $options): MockResponse
    {
        $query = [];
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        $query = new JsonObject($query);

        $reads = new FakeRepositoryReads(self::$records);

        return match ($method . ' ' . (string) parse_url($url, \PHP_URL_PATH)) {
            'GET /xrpc/com.atproto.repo.listRecords' => self::json(...$reads->list($query)),
            'GET /xrpc/com.atproto.repo.getRecord' => self::json(...$reads->get($query)),
            'POST /xrpc/com.atproto.repo.applyWrites' => self::apply($url, $options),
            'GET /xrpc/com.atproto.sync.getLatestCommit' => self::json(...$reads->latestCommit($query)),
            default => self::json(501, ['error' => 'MethodNotImplemented']),
        };
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function apply(string $url, array $options): MockResponse
    {
        try {
            $grant = new FakeResourceAccess(FakeAuthorizationServer::store())->check(
                $options,
                $url,
                FakePdsNonce::value(),
            );
        } catch (FakeOAuthError $error) {
            $bare = 'use_dpop_nonce' === $error->getMessage()
                ? FakeOutages::bareNonceDemand($url, FakePdsNonce::value())
                : null;

            return $bare ?? self::json(
                401,
                ['error' => $error->getMessage()],
                [
                    'www-authenticate' => \sprintf('DPoP error="%s"', $error->getMessage()),
                ],
            );
        }

        $body = JsonObject::fromJson(\is_string($options['body'] ?? null) ? $options['body'] : '');
        $writes = $body->objects('writes');
        $refusal = new FakeRepositoryWrites($grant)->refusal($body, $writes);

        if (null !== $refusal) {
            return self::json($refusal[0], ['error' => $refusal[1]]);
        }

        ++self::$writes;
        (self::$changes[self::$writes] ?? static function (): void {})();
        $records = FakeRepositoryWrites::applied(self::$records, $grant['did'], $writes);

        if (null === $records || self::$writes === self::$failingWrite) {
            return self::json(500, ['error' => 'InternalServerError', 'message' => 'Internal Server Error']);
        }

        self::$records = $records;

        if (self::$writes === self::$lostAnswer) {
            return new MockResponse(info: ['error' => 'Connection reset by peer.']);
        }

        return self::json(200, ['commit' => ['cid' => 'bafyfakecommit', 'rev' => 'fakerev' . self::$writes]]);
    }

    /**
     * Every answer of the PDS carries its nonce.
     *
     * @param array<string, mixed>  $body
     * @param array<string, string> $headers
     */
    private static function json(int $status, array $body, array $headers = []): MockResponse
    {
        return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES), [
            'http_code' => $status,
            'response_headers' => [
                'content-type' => 'application/json',
                'dpop-nonce' => FakePdsNonce::value(),
                ...$headers,
            ],
        ]);
    }
}
