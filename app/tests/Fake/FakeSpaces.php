<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\AtProto\Space\SpaceSupport;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The personal spaces of the fake PDS, io.rssbase.feed.library only, for the holder of an access token that grants
 * them, as the reference PDS serves them. A PDS without spaces asks for a token for any of their methods, as the
 * reference PDS did before. Its state is static, like the rest of the fake network.
 */
final class FakeSpaces
{
    public const string TYPE = 'io.rssbase.feed.library';

    private const string XRPC = FakeAtProtoNetwork::PDS . '/xrpc/com.atproto.space.';

    /** @var array<string, array<string, array<string, array<array-key, mixed>>>> the records by DID, collection and key */
    private static array $records = [];

    private static SpaceSupport $support = SpaceSupport::Present;

    public static function reset(): void
    {
        self::$records = [];
        self::$support = SpaceSupport::Present;
    }

    /**
     * The PDS serves spaces (present), runs an older software that asks for a token for any of their methods (absent),
     * or answers with an error that tells nothing, as behind a failing proxy (unknown).
     */
    public static function serve(SpaceSupport $support): void
    {
        self::$support = $support;
    }

    /**
     * A record that Alice already has in her space, which exists from then on.
     *
     * @param array<array-key, mixed> $value
     */
    public static function put(string $did, string $collection, string $key, array $value): void
    {
        self::$records[$did][$collection][$key] = $value;
    }

    /**
     * Another device deletes the record.
     */
    public static function remove(string $did, string $collection, string $key): void
    {
        unset(self::$records[$did][$collection][$key]);
    }

    /**
     * @return array<string, array<array-key, mixed>> the records of the collection in the space of the account, by key
     */
    public static function records(string $did, string $collection): array
    {
        return self::$records[$did][$collection] ?? [];
    }

    public static function exists(string $did): bool
    {
        return \array_key_exists($did, self::$records);
    }

    public static function handles(string $url): bool
    {
        return str_starts_with($url, self::XRPC);
    }

    /**
     * @param array<string, mixed> $options the options of the HTTP request, as the mock client gives them
     */
    public static function handle(string $method, string $url, array $options): MockResponse
    {
        $route = $method . ' ' . (string) parse_url($url, \PHP_URL_PATH);

        if (SpaceSupport::Unknown === self::$support) {
            return self::json(502, ['error' => 'UpstreamFailure']);
        }

        if (SpaceSupport::Absent === self::$support) {
            return self::json(401, ['error' => 'AuthMissing', 'message' => 'Authentication Required']);
        }

        if ('GET /xrpc/com.atproto.space.authorizeSpaceSync' === $route) {
            return self::json(400, [
                'error' => 'InvalidRequest',
                'message' => 'Incorrect HTTP method (GET) expected POST',
            ]);
        }

        try {
            // A DPoP proof names the address without its query.
            $grant = new FakeResourceAccess(FakeAuthorizationServer::store())->check(
                $options,
                explode('?', $url, limit: 2)[0],
                FakePdsNonce::value(),
                $method,
            );
        } catch (FakeOAuthError $error) {
            return self::json(
                401,
                ['error' => $error->getMessage()],
                [
                    'www-authenticate' => \sprintf('DPoP error="%s"', $error->getMessage()),
                ],
            );
        }

        $request = FakeSpaceAccess::request($url, $options);
        $refusal = FakeSpaceAccess::refusal($grant, $request);
        if (null !== $refusal) {
            return self::json(...$refusal);
        }

        return self::json(...match ($route) {
            'GET /xrpc/com.atproto.space.listRecords' => FakeSpaceReads::list(self::$records, $grant['did'], $request),
            'GET /xrpc/com.atproto.space.getRecord' => FakeSpaceReads::get(self::$records, $grant['did'], $request),
            'POST /xrpc/com.atproto.space.applyWrites' => self::write(FakeSpaceWrites::apply(
                self::$records,
                $grant['did'],
                $request,
            )),
            'POST /xrpc/com.atproto.space.createSpace' => self::write(FakeSpaceWrites::create(
                self::$records,
                $grant['did'],
            )),
            default => [501, ['error' => 'MethodNotImplemented']],
        });
    }

    /**
     * @param array{int, array<string, mixed>, ?array<string, array<string, array<string, array<array-key, mixed>>>>} $result
     *        the answer, and the records after the write when it applies
     *
     * @return array{int, array<string, mixed>}
     */
    private static function write(array $result): array
    {
        [$status, $body, $records] = $result;
        self::$records = $records ?? self::$records;

        return [$status, $body];
    }

    /**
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
