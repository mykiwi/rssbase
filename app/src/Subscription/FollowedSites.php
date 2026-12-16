<?php

declare(strict_types=1);

namespace App\Subscription;

use App\Article\ArticleLine;
use App\Article\LinkedSite;
use App\Feed\FeedAddress;

/**
 * The feeds that an account follows, as "Subscribe" asks whether the account already follows the site of a line: it
 * follows a feed that the page of the article announces, or a feed whose site holds the address of the article. A site
 * holds an address on the same host, "www." left out, under its path, segment by segment: "blog.test/" holds
 * "blog.test/a-post", "video.test/channel/abc" does not hold a video of another channel. A feed without the address of
 * its site holds its whole host.
 */
final readonly class FollowedSites
{
    /**
     * @param array<string, true>         $keys  the keys of the followed feeds (App\Feed\FeedAddress::recordKey())
     * @param array<string, list<string>> $paths the paths of the followed sites, without their last "/", by host
     */
    private function __construct(
        private array $keys,
        private array $paths,
    ) {}

    /**
     * @param iterable<array{record_key: string, url: string, site_url: ?string}> $feeds
     */
    public static function of(iterable $feeds): self
    {
        $keys = [];
        $paths = [];
        foreach ($feeds as $feed) {
            $keys[$feed['record_key']] = true;
            $page = LinkedSite::web($feed['site_url'] ?? '');
            $site = $page ?? LinkedSite::web($feed['url']);
            $host = $site?->getUnicodeHost();
            if (null === $site || null === $host) {
                continue;
            }

            $path = null === $page ? '' : rtrim($site->getPath(), characters: '/');
            $paths[LinkedSite::siteName($host)][] = $path;
        }

        return new self($keys, $paths);
    }

    public function cover(ArticleLine $line): bool
    {
        foreach ($line->announcedFeeds ?? [] as $feed) {
            $key = FeedAddress::tryFrom($feed['url'])?->recordKey();
            if (null !== $key && \array_key_exists($key, $this->keys)) {
                return true;
            }
        }

        return $this->holds($line->address());
    }

    private function holds(?string $address): bool
    {
        $url = null === $address ? null : LinkedSite::web($address);
        $host = $url?->getUnicodeHost();
        if (null === $url || null === $host) {
            return false;
        }

        $path = $url->getPath();

        return array_any(
            $this->paths[LinkedSite::siteName($host)] ?? [],
            static fn(string $site): bool => $path === $site || str_starts_with($path, "{$site}/"),
        );
    }
}
