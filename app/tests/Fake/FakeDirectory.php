<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The directory of Bluesky and the thumbnails of its CDN, in the fake network: it finds an account by the
 * start of its handle or of its name, as the real one does.
 */
final class FakeDirectory
{
    /** As the configuration names them. */
    public const string URL = 'https://public.api.bsky.app';
    public const string CDN = 'https://cdn.bsky.app';

    /** In the directory only, hidden from visitors who are not signed in. */
    public const string ALINA = 'alina.fake.test';
    public const string ALINA_DID = 'did:plc:alina34567abcdefghijklm';

    private const string SEARCH = self::URL . '/xrpc/app.bsky.actor.searchActorsTypeahead?';

    /** @var list<array<string, mixed>> the accounts, as the directory describes them */
    private static array $accounts = [];

    private static bool $slow = false;

    public static function reset(): void
    {
        self::$accounts = [];
        self::$slow = false;

        self::add(
            FakeAtProtoNetwork::ALICE,
            FakeAtProtoNetwork::ALICE_DID,
            displayName: 'Alice',
            avatar: FakeAtProtoNetwork::ALICE_AVATAR_CID,
        );
        self::add(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);
        self::add(self::ALINA, self::ALINA_DID, displayName: 'Alina', labels: ['!no-unauthenticated']);

        FakeAtProtoNetwork::publish(
            self::thumbnailUrl(FakeAtProtoNetwork::ALICE_DID, FakeAtProtoNetwork::ALICE_AVATAR_CID),
            (string) base64_decode(FakeAtProtoNetwork::AVATAR_PNG, strict: true),
            contentType: 'image/png',
        );
    }

    /**
     * @param list<string> $labels
     */
    public static function add(
        string $handle,
        string $did,
        ?string $displayName = null,
        ?string $avatar = null,
        array $labels = [],
    ): void {
        self::$accounts[] = array_filter(
            [
                'did' => $did,
                'handle' => $handle,
                'displayName' => $displayName,
                'avatar' => null === $avatar ? null : self::CDN . "/img/avatar/plain/{$did}/{$avatar}",
                'labels' => array_map(static fn(string $label): array => ['src' => $did, 'val' => $label], $labels),
            ],
            static fn(mixed $value): bool => null !== $value,
        );
    }

    /**
     * From now on, the directory never answers within the time limit of the client.
     */
    public static function makeSlow(): void
    {
        self::$slow = true;
    }

    public static function thumbnailUrl(string $did, string $cid): string
    {
        return self::CDN . "/img/avatar_thumbnail/plain/{$did}/{$cid}";
    }

    public static function answers(string $url): bool
    {
        return str_starts_with($url, self::SEARCH);
    }

    public static function search(string $url): MockResponse
    {
        if (self::$slow) {
            // An empty chunk is a pause longer than the timeout of the client.
            return new MockResponse(['']);
        }

        $query = [];
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        $term = \is_string($query['q'] ?? null) ? $query['q'] : '';
        $limit = is_numeric($query['limit'] ?? null) ? (int) $query['limit'] : 10;

        $matches = array_filter(
            self::$accounts,
            static fn(array $account): bool => (
                str_starts_with((string) $account['handle'], $term)
                || str_starts_with(strtolower((string) ($account['displayName'] ?? '')), $term)
            ),
        );

        return new MockResponse(
            json_encode(
                ['actors' => \array_slice(array_values($matches), offset: 0, length: $limit)],
                \JSON_THROW_ON_ERROR,
            ),
            ['response_headers' => ['content-type' => 'application/json']],
        );
    }
}
