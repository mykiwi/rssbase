<?php

declare(strict_types=1);

namespace App\Article;

/**
 * Another copy of an article in the feeds of the account (App\Repository\ArticleCopy), as the page of the article
 * names it.
 */
final readonly class ArticleSource
{
    /**
     * @param ?string $entry the address of the entry, when it leads elsewhere than the article: the post of a channel,
     *                       the thread of a discussion
     */
    public function __construct(
        public FeedOfLine $feed,
        public ?string $entry,
    ) {}

    /**
     * The site of the entry, without "www.": "t.me".
     */
    public function entrySite(): ?string
    {
        return LinkedSite::nameOf($this->entry);
    }
}
