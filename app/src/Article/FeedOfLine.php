<?php

declare(strict_types=1);

namespace App\Article;

/**
 * The feed of an article, as its line shows it.
 */
final readonly class FeedOfLine
{
    /**
     * @param string  $title   the title of the subscription, else the one the feed announces, else its address
     * @param ?string $iconUrl the icon of the site of the feed, null until one is found
     */
    public function __construct(
        public string $key,
        public string $title,
        public ?string $iconUrl,
    ) {}
}
