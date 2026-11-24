<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * The address of a feed, and the identity of the feed it names: two addresses that differ only by their scheme, the
 * case of their host, a default port, a fragment or the slashes at the end of their path name the same feed. The key
 * of a subscription record derives from this identity. The lexicon documents both, with test vectors, so that another
 * reader computes the same key.
 *
 * @see ../../../lexicons/README.md
 */
final readonly class FeedAddress implements \Stringable
{
    private const int MAX_LENGTH = 2048;
    private const array DEFAULT_PORTS = ['http' => 80, 'https' => 443];
    private const array NO_PARTS = [
        'scheme' => '',
        'host' => '',
        'port' => null,
        'user' => null,
        'pass' => null,
        'path' => '',
        'query' => null,
    ];

    private function __construct(
        public string $value,
        private string $normalized,
    ) {}

    public static function tryFrom(string $value): ?self
    {
        $parts =
            \strlen($value) <= self::MAX_LENGTH && 0 === preg_match('/[\s\x00-\x1F\x7F]/', $value)
                ? parse_url($value)
                : false;
        $normalized = \is_array($parts) ? self::normalized($parts + self::NO_PARTS) : null;

        return null === $normalized ? null : new self($value, $normalized);
    }

    /**
     * The SHA-256 digest of the normalized address, in lowercase base32 without padding: 52 characters.
     */
    public function recordKey(): string
    {
        return Base32::encode(hash('sha256', $this->normalized, binary: true));
    }

    public function __toString(): string
    {
        return $this->value;
    }

    /**
     * @param array{scheme: string, host: string, port: ?int, user: ?string, pass: ?string, path: string, query: ?string, fragment?: string} $parts
     */
    private static function normalized(array $parts): ?string
    {
        $defaultPort = self::DEFAULT_PORTS[strtolower($parts['scheme'])] ?? null;

        // The record is public: an address with credentials would publish them.
        if (null === $defaultPort || '' === $parts['host'] || null !== $parts['user'] || null !== $parts['pass']) {
            return null;
        }

        return (
            mb_strtolower($parts['host'])
            . (\in_array($parts['port'], [null, $defaultPort], strict: true) ? '' : ":{$parts['port']}")
            . rtrim($parts['path'], characters: '/')
            . (null === $parts['query'] ? '' : "?{$parts['query']}")
        );
    }
}
