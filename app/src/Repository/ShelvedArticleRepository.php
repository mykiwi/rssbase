<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\ArticleLine;
use App\Article\ArticlePage;
use App\Article\ListCursor;
use App\Article\Shelf;
use App\AtProto\Identity\Did;
use Doctrine\DBAL\Connection;

/**
 * The shelves of an account (App\Article\Shelf): one line for all the copies of an article (account_article). The rows
 * of a feed that the account left stay, out of the lists.
 */
final readonly class ShelvedArticleRepository
{
    use ReadsArticleLines;

    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * A page of the articles that the account keeps on a shelf (ReadsArticleLines).
     *
     * @return list<ArticleLine>
     */
    public function findLines(
        Did $did,
        Shelf $shelf,
        ?ListCursor $before,
        ?ListCursor $after,
        int $limit = ArticlePage::SIZE + 1,
    ): array {
        $state = self::state('account_article');
        $relayed = self::relayed();
        $followed = self::followedFeed('account_article.feed_id');
        $kept = match ($shelf) {
            Shelf::Favorites => 'account_article.favorite_at IS NOT NULL',
            Shelf::Later => 'account_article.later_at IS NOT NULL',
        };

        return $this->pageOf('account_article', static fn(string $place, string $order): string => <<<SQL
            SELECT article.article_id, article.title, article.url, {$relayed}, article.published_at,
                article.reading_minutes, feed.record_key,
                COALESCE(account_feed.title, feed.title, feed.url) AS feed_title, feed.icon_url,
                COALESCE(feed.site_url, feed.url) AS feed_site,
                {$state}, account_article.other_copies
            FROM account
            JOIN account_article ON account_article.account_id = account.account_id
            JOIN account_feed ON account_feed.account_id = account.account_id AND account_feed.feed_id = {$followed}
            JOIN article ON article.article_id = account_article.article_id
            JOIN feed ON feed.feed_id = account_feed.feed_id
            WHERE account.did = :did AND {$kept} {$place}
            {$order} LIMIT {$limit}
            SQL, ['did' => $did->value], $before, $after);
    }

    private function connection(): Connection
    {
        return $this->connection;
    }
}
