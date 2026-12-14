<?php

declare(strict_types=1);

namespace App\Feed\NewAddress;

use App\Feed\FeedAddress;
use Uri\WhatWg\Url;

/**
 * The addresses that the first wave of a search reads, each once and never the failing one: the page of the site and
 * the home pages of the hosts of the site and of the feed, whose announced feeds count, then the usual addresses of a
 * feed on the site. A feed that never answered has no site: only the home page of its host counts (ofHost).
 */
final readonly class SiteAddresses
{
    private const array USUAL_PATHS = ['/feed', '/rss.xml', '/atom.xml', '/index.xml'];

    /**
     * @param array<string, FeedAddress> $pages by key
     * @param array<string, FeedAddress> $usual by key
     */
    private function __construct(
        public array $pages,
        public array $usual,
    ) {}

    /**
     * @param ?FeedAddress $site the site that the feed named, else its own address
     */
    public static function ofSite(FeedAddress $old, ?FeedAddress $site): self
    {
        $site ??= $old;

        return self::of($old, [$site, self::at($site, '/'), self::at($old, '/')], array_map(
            static fn(string $path): ?FeedAddress => self::at($site, $path),
            self::USUAL_PATHS,
        ));
    }

    /**
     * For a feed that never answered.
     */
    public static function ofHost(FeedAddress $old): self
    {
        return self::of($old, [self::at($old, '/')], []);
    }

    /**
     * @return array<string, FeedAddress> the pages, then the usual addresses
     */
    public function all(): array
    {
        return [...$this->pages, ...$this->usual];
    }

    /**
     * @param list<?FeedAddress> $pages
     * @param list<?FeedAddress> $usual
     */
    private static function of(FeedAddress $old, array $pages, array $usual): self
    {
        $pages = self::byKey($pages, except: [$old]);

        return new self($pages, self::byKey($usual, except: [$old, ...array_values($pages)]));
    }

    /**
     * @param list<?FeedAddress> $addresses
     * @param list<FeedAddress>  $except
     *
     * @return array<string, FeedAddress> each address once, without those of $except, by key
     */
    private static function byKey(array $addresses, array $except): array
    {
        $byKey = [];
        foreach (array_filter($addresses) as $address) {
            $byKey[$address->recordKey()] ??= $address;
        }

        foreach ($except as $address) {
            unset($byKey[$address->recordKey()]);
        }

        return $byKey;
    }

    /**
     * The address at this path on the host of another address.
     */
    private static function at(FeedAddress $address, string $path): ?FeedAddress
    {
        $url = Url::parse($address->value)?->withPath($path)->withQuery(null)->withFragment(null);

        return FeedAddress::tryFrom($url?->toAsciiString() ?? '');
    }
}
