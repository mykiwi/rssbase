<?php

declare(strict_types=1);

namespace App\Article;

/**
 * An article as a list shows it, with its feed.
 */
final readonly class ArticleLine
{
    /**
     * @param ListCursor $place    the date and the id of the article, which order the lists
     * @param ?string    $url      the address of the entry, as its feed gives it
     * @param ?string    $target   the article that the entry relays (ArticleTarget), only for an account that puts the
     *                             feed in the category "aggregator"
     * @param bool       $favorite    whether the account keeps the article in Shelf::Favorites
     * @param bool       $later       whether the account keeps the article in Shelf::Later
     * @param int        $otherCopies the copies of the article in the other feeds of the account, the N of "+N
     *                                sources": none on the page of a feed, which speaks of its entries only
     * @param ?list<array{url: string, title: string}> $announcedFeeds the feeds that the page of the article
     *                                announces (App\Feed\Announced\), only for an account that puts the feed in the
     *                                category "aggregator"
     * @param bool       $proposesSubscription whether the line proposes "Subscribe" to its site
     *                                (App\Subscription\SiteProposals)
     */
    // The columns of a line, as the statements of the lists select them.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        public ListCursor $place,
        public string $title,
        public ?string $url,
        public ?string $target,
        public ?int $readingMinutes,
        public FeedOfLine $feed,
        public ReadingState $state,
        public bool $favorite,
        public bool $later,
        public int $otherCopies = 0,
        public ?array $announcedFeeds = null,
        public bool $proposesSubscription = false,
    ) {}

    public function proposingSubscription(): self
    {
        return clone($this, ['proposesSubscription' => true]);
    }

    /**
     * The address that the line and "Original" lead to: the target, else the address of the entry.
     */
    public function address(): ?string
    {
        return $this->target ?? $this->url;
    }

    /**
     * The site of the entry, without "www.", when a target replaces its address: "t.me".
     */
    public function entrySite(): ?string
    {
        return null === $this->target ? null : LinkedSite::nameOf($this->url);
    }

    /**
     * The address after its host, which the icon of the site stands for: "/2026/12/a-post?p=3".
     */
    public function path(): ?string
    {
        $address = $this->address();
        $parts = null === $address ? false : parse_url($address);
        if (false === $parts) {
            return null;
        }

        $query = $parts['query'] ?? null;

        return rawurldecode(($parts['path'] ?? '/') . (null === $query ? '' : "?{$query}"));
    }

    /**
     * The site of the address when it is not the site of the feed, which the line names before the path.
     */
    public function linkedSite(): ?LinkedSite
    {
        return LinkedSite::of($this->address(), $this->feed->site);
    }

    /**
     * The address before its path, as written: "https://www.blog.test".
     */
    public function origin(): ?string
    {
        $address = $this->address();
        $parts = null === $address ? false : parse_url($address);
        if (false === $parts) {
            return null;
        }

        $scheme = $parts['scheme'] ?? null;
        $host = $parts['host'] ?? null;
        if (null === $scheme || null === $host) {
            return null;
        }

        $port = $parts['port'] ?? null;

        return "{$scheme}://{$host}" . (null === $port ? '' : ":{$port}");
    }
}
