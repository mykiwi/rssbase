<?php

declare(strict_types=1);

namespace App\Article;

use Uri\WhatWg\Url;

/**
 * The site of an article that lives elsewhere than the site of its feed, as the links of an aggregator do: its line
 * names that site and shows its icon (App\Feed\Icon\SiteIcons) instead of the icon of the feed. A "www." in front of
 * a host makes no other site.
 */
final readonly class LinkedSite
{
    /**
     * @param string $origin the scheme, the host in ASCII and the port, which the icon of the site is kept under:
     *                       "https://www.xn--bcher-kva.test"
     * @param string $name   the host as a reader reads it, without "www.": "bücher.test"
     */
    private function __construct(
        public string $origin,
        public string $name,
    ) {}

    /**
     * @param string $feedSite the site of the feed, else the address of the feed
     */
    public static function of(?string $article, string $feedSite): ?self
    {
        $url = null === $article ? null : self::web($article);
        $host = $url?->getUnicodeHost();
        $feedHost = self::web($feedSite)?->getUnicodeHost();
        if (
            null === $url
            || null === $host
            || self::siteName($host) === (null === $feedHost ? null : self::siteName($feedHost))
        ) {
            return null;
        }

        $port = $url->getPort();

        return new self(
            "{$url->getScheme()}://{$url->getAsciiHost()}" . (null === $port ? '' : ":{$port}"),
            self::siteName($host),
        );
    }

    /**
     * An http or https address, the only ones that name a site.
     */
    public static function web(string $address): ?Url
    {
        $url = Url::parse($address);

        return null !== $url && \in_array($url->getScheme(), ['http', 'https'], strict: true) ? $url : null;
    }

    /**
     * The site of an http or https address, as a reader reads it: "t.me".
     */
    public static function nameOf(?string $address): ?string
    {
        $host = null === $address ? null : self::web($address)?->getUnicodeHost();

        return null === $host ? null : self::siteName($host);
    }

    public static function siteName(string $host): string
    {
        return str_starts_with($host, 'www.') ? substr($host, offset: 4) : $host;
    }
}
