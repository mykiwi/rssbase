<?php

declare(strict_types=1);

namespace App\Article;

use App\AtProto\Identity\Did;
use App\Repository\ArticleRepository;
use App\Repository\ReadArticleRepository;
use App\Repository\ShelvedArticleRepository;
use App\Repository\UnreadArticleRepository;

/**
 * The lists that a reader browses: the unread articles of the account, all the articles of one of its feeds, the
 * articles of one of its shelves, or its history.
 */
final readonly class ArticleLists
{
    /**
     * The name of the history among the lists that the page of an article follows.
     */
    public const string HISTORY = 'history';

    public function __construct(
        private ArticleRepository $articles,
        private UnreadArticleRepository $unread,
        private ReadArticleRepository $read,
        private ShelvedArticleRepository $shelved,
    ) {}

    /**
     * @param ?string $list null for the unread articles, the value of a Shelf, or the key of a feed, which is longer
     *
     * @return list<ArticleLine> as ReadsArticleLines orders them
     */
    public function lines(
        Did $did,
        ?string $list,
        ?ListCursor $before,
        ?ListCursor $after,
        int $limit = ArticlePage::SIZE + 1,
    ): array {
        $shelf = null === $list ? null : Shelf::tryFrom($list);

        return match (true) {
            null === $list => $this->unread->findLines($did, $before, $after, $limit),
            null !== $shelf => $this->shelved->findLines($did, $shelf, $before, $after, $limit),
            default => $this->articles->findLines($did, $list, $before, $after, $limit),
        };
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
