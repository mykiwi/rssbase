<?php

declare(strict_types=1);

namespace App\Article;

use App\Feed\FeedAddress;
use Symfony\Component\Uid\Uuid;
use Uri\WhatWg\Url;

/**
 * The key of the address of an article: two copies of an article, in one feed or in several, lead to the same key.
 * The address is normalized as the address of a feed (App\Feed\FeedAddress): its scheme, a default port, its fragment
 * and the slashes at the end of its path do not count. The tracking parameters "utm_*" do not count either; every
 * other parameter counts. The key is the first 16 bytes of the SHA-256 digest of that form.
 */
final class ArticleAddress
{
    public const int KEY_LENGTH = 16;

    /**
     * @return ?string 16 bytes, null when the address is missing or is not one that FeedAddress accepts
     */
    public static function keyOf(?string $address): ?string
    {
        $url = null === $address ? null : Url::parse($address);
        $kept = null === $url ? null : FeedAddress::tryFrom(self::withoutTracking($url)->toAsciiString());

        return null === $kept ? null : substr($kept->digest(), offset: 0, length: self::KEY_LENGTH);
    }

    /**
     * The key of an entry: the one of its address, or else the id of its article, so that an entry without an address
     * is the same article as no other.
     */
    public static function ofEntry(?string $address, Uuid $article): string
    {
        return self::keyOf($address) ?? $article->toBinary();
    }

    private static function withoutTracking(Url $url): Url
    {
        $parameters = array_filter(
            explode('&', $url->getQuery() ?? ''),
            static fn(string $parameter): bool => '' !== $parameter && !self::tracks($parameter),
        );

        return $url->withQuery([] === $parameters ? null : implode('&', $parameters));
    }

    private static function tracks(string $parameter): bool
    {
        $name = explode('=', $parameter, limit: 2)[0];

        return str_starts_with(strtolower(rawurldecode($name)), 'utm_');
    }
}
