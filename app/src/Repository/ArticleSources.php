<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\ArticleSource;
use App\Article\FeedOfLine;
use App\AtProto\Identity\Did;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Uid\Uuid;

/**
 * The other sources of an article, which its page names (ArticleCopy).
 */
final readonly class ArticleSources
{
    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * The other copies of the article in the feeds that the account follows, whichever copy it is: the originals
     * first, then the oldest.
     *
     * @return list<ArticleSource>
     */
    public function of(Did $did, Uuid $id): array
    {
        $key = ArticleCopy::key('article', 'account.account_id', 'account_feed.feed_id');
        $followed = ArticleCopy::followedFeed('account.account_id', 'article.feed_id');
        $copies = ArticleCopy::of('kept');
        /** @var list<array{record_key: string, feed_title: string, icon_url: ?string, feed_site: string, entry: ?string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<SQL
            WITH kept AS (
                SELECT 0 AS account_article_id, account.account_id, {$key} AS address_key FROM account
                JOIN article ON article.article_id = :id
                JOIN account_feed ON account_feed.account_id = account.account_id
                    AND account_feed.feed_id = {$followed}
                WHERE account.did = :did
            )
            SELECT feed.record_key, COALESCE(account_feed.title, feed.title, feed.url) AS feed_title,
                feed.icon_url, COALESCE(feed.site_url, feed.url) AS feed_site,
                CASE WHEN article.address_key IS NOT kept.address_key THEN article.url END AS entry
            FROM ({$copies}) AS copies
            JOIN kept ON true
            JOIN article ON article.article_id = copies.article_id
            JOIN account_feed ON account_feed.account_id = kept.account_id
                AND account_feed.feed_id = copies.followed_feed_id
            JOIN feed ON feed.feed_id = account_feed.feed_id
            WHERE copies.article_id <> :id
            ORDER BY copies.original DESC, copies.published_at, copies.arrival
            SQL, ['did' => $did->value, 'id' => $id->toBinary()], ['id' => ParameterType::BINARY]);

        return array_map(
            static fn(array $row): ArticleSource => new ArticleSource(
                new FeedOfLine($row['record_key'], $row['feed_title'], $row['icon_url'], $row['feed_site']),
                $row['entry'],
            ),
            $rows,
        );
    }
}
