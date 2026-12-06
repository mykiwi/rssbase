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
     * @param bool       $favorite whether the account keeps the article in Shelf::Favorites
     * @param bool       $later    whether the account keeps the article in Shelf::Later
     */
    // The columns of a line, as the statements of the lists select them.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        public ListCursor $place,
        public string $title,
        public ?string $url,
        public ?int $readingMinutes,
        public FeedOfLine $feed,
        public ReadingState $state,
        public bool $favorite,
        public bool $later,
    ) {}

    /**
     * The address of the article after its host, which the icon of the site stands for: "/2026/12/a-post?p=3".
     */
    public function path(): ?string
    {
        $parts = null === $this->url ? false : parse_url($this->url);
        if (false === $parts) {
            return null;
        }

        $query = $parts['query'] ?? null;

        return rawurldecode(($parts['path'] ?? '/') . (null === $query ? '' : "?{$query}"));
    }

    /**
     * The site of the article when it is not the site of its feed, which the line names before the path.
     */
    public function linkedSite(): ?LinkedSite
    {
        return LinkedSite::of($this->url, $this->feed->site);
    }

    /**
     * The address of the article before its path, as the feed wrote it: "https://www.blog.test".
     */
    public function origin(): ?string
    {
        $parts = null === $this->url ? false : parse_url($this->url);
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
