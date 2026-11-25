<?php

declare(strict_types=1);

namespace App\Article;

use App\Article\Full\FullArticle;

/**
 * An article of a feed that the account follows, as its page shows it.
 */
final readonly class ReadableArticle
{
    /**
     * @param ?string $siteUrl the site of the feed, which the relative addresses of a content without link resolve
     *                         against
     */
    public function __construct(
        public ArticleLine $line,
        public ?string $author,
        public ?string $siteUrl,
        public FullArticle $full,
    ) {}

    /**
     * The address that the relative addresses of its content resolve against.
     */
    public function base(): ?string
    {
        return $this->line->url ?? $this->siteUrl;
    }
}
