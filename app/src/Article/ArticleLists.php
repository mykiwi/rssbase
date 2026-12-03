<?php

declare(strict_types=1);

namespace App\Article;

use App\AtProto\Identity\Did;
use App\Repository\ArticleRepository;
use App\Repository\UnreadArticleRepository;

/**
 * The lists that a reader browses: the unread articles of the account, or all the articles of one of its feeds.
 */
final readonly class ArticleLists
{
    public function __construct(
        private ArticleRepository $articles,
        private UnreadArticleRepository $unread,
    ) {}

    /**
     * @param ?string $feedKey the feed whose list this is, null for the unread articles
     *
     * @return list<ArticleLine> as ReadsArticleLines orders them
     */
    public function lines(
        Did $did,
        ?string $feedKey,
        ?ListCursor $before,
        ?ListCursor $after,
        int $limit = ArticlePage::SIZE + 1,
    ): array {
        return null === $feedKey
            ? $this->unread->findLines($did, $before, $after, $limit)
            : $this->articles->findLines($did, $feedKey, $before, $after, $limit);
    }

    /**
     * Whether a followed feed has an article: the list of the unread articles is then empty because all are read.
     */
    public function hasArticles(Did $did): bool
    {
        return $this->articles->hasArticles($did);
    }
}
