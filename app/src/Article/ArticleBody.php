<?php

declare(strict_types=1);

namespace App\Article;

/**
 * The contents of an article, raw, as the feed and the site gave them. They become HTML to display only through
 * ArticleContent.
 */
final readonly class ArticleBody
{
    public function __construct(
        public ?string $content = null,
        public ?string $fullContent = null,
    ) {}
}
