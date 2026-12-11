<?php

declare(strict_types=1);

namespace App\Feed;

use Uri\WhatWg\Url;

/**
 * The address of a feed, and the identity of the feed it names. The address is kept as the WHATWG URL Standard
 * serializes it, so that a typed address and a link found in a page reach one form: its host in ASCII, its path and
 * query percent-encoded, without dot segments. Two addresses that differ then only by their scheme, a default port, a
 * fragment or the slashes at the end of their path name the same feed. The key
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
        // The URL Standard would repair what the address checks refuse: it reads "https:///feed" as "https://feed/".
        $canonical = null === self::normalized($value) ? null : Url::parse($value)?->toAsciiString();
        $normalized = null === $canonical ? null : self::normalized($canonical);

        return null === $canonical || null === $normalized ? null : new self($canonical, $normalized);
    }

    /**
     * The SHA-256 digest of the normalized address, in lowercase base32 without padding: 52 characters.
     */
    public function recordKey(): string
    {
        return Base32::encode($this->digest());
    }

    /**
     * The SHA-256 digest of the normalized address, 32 bytes.
     */
    public function digest(): string
    {
        return hash('sha256', $this->normalized, binary: true);
    }

    public function __toString(): string
    {
        return $this->value;
    }

    private static function normalized(string $value): ?string
    {
        $parts =
            \strlen($value) <= self::MAX_LENGTH && 0 === preg_match('/[\s\x00-\x1F\x7F]/', $value)
                ? parse_url($value)
                : false;

        return \is_array($parts) ? self::normalizedParts($parts + self::NO_PARTS) : null;
    }

    /**
     * @param array{scheme: string, host: string, port: ?int, user: ?string, pass: ?string, path: string, query: ?string, fragment?: string} $parts
     */
    private static function normalizedParts(array $parts): ?string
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
