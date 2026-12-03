<?php

declare(strict_types=1);

namespace App\Article;

/**
 * A page of the history, the last read first, and the places where the pages next to it start, as ArticlePage does
 * for the lists of articles.
 */
final readonly class HistoryPage
{
    /**
     * @param list<ReadLine> $lines
     * @param ?HistoryCursor $older where the page of articles read before starts, null when there are none
     * @param ?HistoryCursor $newer where the page of articles read after ends, null on the first page
     */
    public function __construct(
        public array $lines,
        public ?HistoryCursor $older,
        public ?HistoryCursor $newer,
    ) {}

    /**
     * @param list<ReadLine> $lines up to SIZE + 1 lines, the last read first, read before the cursor
     */
    public static function olderThan(array $lines, ?HistoryCursor $from): self
    {
        $page = \array_slice($lines, offset: 0, length: ArticlePage::SIZE);
        $first = $page[0] ?? null;
        $last = $page[\count($page) - 1] ?? null;

        return new self(
            $page,
            \count($lines) > ArticlePage::SIZE && null !== $last ? $last->place : null,
            null === $from ? null : $first->place ?? $from,
        );
    }

    /**
     * @param list<ReadLine> $lines up to SIZE + 1 lines, the first read first, read after the cursor
     */
    public static function newerThan(array $lines, HistoryCursor $from): self
    {
        $page = array_reverse(\array_slice($lines, offset: 0, length: ArticlePage::SIZE));
        $first = $page[0] ?? null;
        $last = $page[\count($page) - 1] ?? null;

        return new self(
            $page,
            $last->place ?? $from,
            \count($lines) > ArticlePage::SIZE && null !== $first ? $first->place : null,
        );
    }
}
