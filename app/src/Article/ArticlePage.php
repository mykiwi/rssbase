<?php

declare(strict_types=1);

namespace App\Article;

/**
 * A page of a list of articles, the most recent first, and the places where the pages next to it start.
 */
final readonly class ArticlePage
{
    public const int SIZE = 50;

    /**
     * @param list<ArticleLine> $lines
     * @param ?ListCursor       $older where the page of older articles starts, null when there are none
     * @param ?ListCursor       $newer where the page of newer articles ends, null on the first page
     */
    public function __construct(
        public array $lines,
        public ?ListCursor $older,
        public ?ListCursor $newer,
    ) {}

    /**
     * @param list<ArticleLine> $lines up to SIZE + 1 lines, the most recent first, older than the cursor
     * @param ?ListCursor       $from  the cursor that the page starts after, null for the first page
     */
    public static function olderThan(array $lines, ?ListCursor $from): self
    {
        $page = \array_slice($lines, offset: 0, length: self::SIZE);
        $first = $page[0] ?? null;
        $last = $page[\count($page) - 1] ?? null;

        return new self(
            $page,
            \count($lines) > self::SIZE && null !== $last ? $last->place : null,
            null === $from ? null : $first->place ?? $from,
        );
    }

    /**
     * @param list<ArticleLine> $lines up to SIZE + 1 lines, the oldest first, newer than the cursor
     */
    public static function newerThan(array $lines, ListCursor $from): self
    {
        $page = array_reverse(\array_slice($lines, offset: 0, length: self::SIZE));
        $first = $page[0] ?? null;
        $last = $page[\count($page) - 1] ?? null;

        return new self(
            $page,
            $last->place ?? $from,
            \count($lines) > self::SIZE && null !== $first ? $first->place : null,
        );
    }
}
