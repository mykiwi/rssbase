<?php

declare(strict_types=1);

namespace App\Article;

/**
 * A line of the history: an article that the account read, and its place in the order of reading.
 */
final readonly class ReadLine
{
    public function __construct(
        public ArticleLine $line,
        public HistoryCursor $place,
    ) {}
}
