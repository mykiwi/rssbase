<?php

declare(strict_types=1);

namespace App\Article;

use App\Article\Full\FullArticle;

/**
 * An article of a feed that the account follows, as its page shows it. The line names the feed that the account
 * follows; an article of an old address of that feed (App\Entity\MovedFeed) keeps its content with its own feed.
 */
final readonly class ReadableArticle
{
    /**
     * @param ?string $siteUrl    the site of the feed of the article, which the relative addresses of a content
     *                            without link resolve against
     * @param string  $contentKey the key of the feed of the article, which names the file of its content
     *                            (ArticleBodies)
     */
    public function __construct(
        public ArticleLine $line,
        public ?string $author,
        public ?string $siteUrl,
        public FullArticle $full,
        public string $contentKey,
    ) {}

    /**
     * The address that the relative addresses of its content resolve against.
     */
    public function base(): ?string
    {
        return $this->line->url ?? $this->siteUrl;
    }
}
