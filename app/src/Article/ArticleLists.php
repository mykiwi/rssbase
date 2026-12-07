<?php

declare(strict_types=1);

namespace App\Article;

use App\AtProto\Identity\Did;
use App\Repository\ArrivedArticles;
use App\Repository\ArticleRepository;
use App\Repository\ReadArticleRepository;
use App\Repository\ShelvedArticleRepository;
use App\Repository\UnreadArticleRepository;

/**
 * The lists that a reader browses: the unread articles of the account or of one of its categories, all the articles
 * of one of its feeds, the articles of one of its shelves, or its history.
 */
final readonly class ArticleLists
{
    /**
     * The name of the history among the lists that the page of an article follows.
     */
    public const string HISTORY = 'history';

    /**
     * The prefix of the list of the unread articles of a category, before its folded name.
     */
    public const string CATEGORY = 'category:';

    public function __construct(
        private ArticleRepository $articles,
        private UnreadArticleRepository $unread,
        private ReadArticleRepository $read,
        private ShelvedArticleRepository $shelved,
        private ArrivedArticles $arrived,
    ) {}

    /**
     * @param ?string $list      null for the unread articles, the value of a Shelf, the key of a feed, which is
     *                           longer, or the folded name of a category after CATEGORY for its unread articles
     * @param ?int    $shownUpTo the last article that the list holds (ArrivedArticles), null for all: no article
     *                           arrives on a shelf
     *
     * @return list<ArticleLine> as ReadsArticleLines orders them
     */
    // The bounds of a page, as every list takes them, then the last article that the list holds.
    // @mago-expect lint:excessive-parameter-list
    public function lines(
        Did $did,
        ?string $list,
        ?ListCursor $before,
        ?ListCursor $after,
        int $limit = ArticlePage::SIZE + 1,
        ?int $shownUpTo = null,
    ): array {
        $shelf = null === $list ? null : Shelf::tryFrom($list);

        return match (true) {
            null === $list => $this->unread->findLines($did, $before, $after, $limit, $shownUpTo),
            null !== $shelf => $this->shelved->findLines($did, $shelf, $before, $after, $limit),
            str_starts_with($list, self::CATEGORY) => $this->unread->findLines(
                $did,
                $before,
                $after,
                $limit,
                $shownUpTo,
                substr($list, \strlen(self::CATEGORY)),
            ),
            default => $this->articles->findLines($did, $list, $before, $after, $limit, $shownUpTo),
        };
    }

    /**
     * A page of the list (lines()), up to the last article that it holds.
     */
    public function page(Did $did, ?string $list, ?ListCursor $before, ?ListCursor $after, ?int $shownUpTo): ArticlePage
    {
        return null === $after
            ? ArticlePage::olderThan($this->lines($did, $list, $before, after: null, shownUpTo: $shownUpTo), $before)
            : ArticlePage::newerThan(
                $this->lines($did, $list, before: null, after: $after, shownUpTo: $shownUpTo),
                $after,
            );
    }

    /**
     * The last article that a list of the unread articles, of a category or of a feed, holds: the last one of RssBase when the list
     * first shows, and again on an empty first page, which hides nothing that the reader saw. That page then shows what
     * arrived, and holds what arrives next.
     */
    public function shownUpTo(Did $did, ?string $list, ?ListCursor $before, ?ListCursor $after, ?int $shownUpTo): int
    {
        if (
            null === $shownUpTo
            || null === $before
            && null === $after
            && [] === $this->lines($did, $list, before: null, after: null, limit: 1, shownUpTo: $shownUpTo)
        ) {
            return $this->arrived->last();
        }

        return $shownUpTo;
    }

    /**
     * The articles before and after this one in the list that the reader comes from.
     *
     * @param ?string $from HISTORY, the list of lines()
     *
     * @return array{?ArticleLine, ?ArticleLine} the previous article, then the next one
     */
    public function neighbors(Did $did, ArticleLine $line, ?string $from): array
    {
        if (self::HISTORY !== $from) {
            return [
                $this->lines($did, $from, before: null, after: $line->place, limit: 1)[0] ?? null,
                $this->lines($did, $from, before: $line->place, after: null, limit: 1)[0] ?? null,
            ];
        }

        $place = $this->read->findPlace($did, $line->place->id);

        return (
            null === $place
                ? [null, null]
                : [
                    ($this->read->findLines($did, before: null, after: $place, limit: 1)[0] ?? null)?->line,
                    ($this->read->findLines($did, before: $place, after: null, limit: 1)[0] ?? null)?->line,
                ]
        );
    }

    /**
     * Whether a followed feed has an article: the list of the unread articles is then empty because all are read.
     */
    public function hasArticles(Did $did): bool
    {
        return $this->articles->hasArticles($did);
    }
}
