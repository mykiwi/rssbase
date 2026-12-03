<?php

declare(strict_types=1);

namespace App\Article;

/**
 * An article as a list shows it, with its feed.
 */
final readonly class ArticleLine
{
    /**
     * @param ListCursor $place the date and the id of the article, which order the lists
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
    ) {}
}
