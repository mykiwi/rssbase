<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\ArticleTarget;

/**
 * What a copy of an article is for an account, in SQL. A copy is an article of a feed that the account follows, or of
 * an old address of such a feed (App\Entity\MovedFeed). Its key for the account is the key of its target when the
 * account puts that feed in the category "aggregator" and the entry has a target, else the key of its address
 * (App\Article\ArticleAddress). A copy is an original when it does not take its target and its address stays on the
 * site of its feed, a relay otherwise.
 *
 * The row of account_article of a key shows the original that came first, else the most recent relay by the date of
 * its entry. Its other copies are the N of "+N sources".
 */
final class ArticleCopy
{
    /**
     * The feed of the index of the account under which an article of a feed shows: the feed itself, or the feed whose
     * address replaced it on the screen "Edit" (App\Entity\MovedFeed).
     */
    public static function followedFeed(string $account, string $feedId): string
    {
        return <<<SQL
            COALESCE((
                SELECT moved_feed.to_feed_id FROM moved_feed
                WHERE moved_feed.account_id = {$account} AND moved_feed.from_feed_id = {$feedId}
            ), {$feedId})
            SQL;
    }

    /**
     * Whether the account puts the feed in the category "aggregator".
     */
    public static function inAggregator(string $account, string $feedId): string
    {
        $category = ArticleTarget::CATEGORY;

        return <<<SQL
            EXISTS (
                SELECT 1 FROM account_feed_category
                WHERE account_feed_category.account_id = {$account}
                    AND account_feed_category.feed_id = {$feedId}
                    AND account_feed_category.folded = '{$category}'
            )
            SQL;
    }

    /**
     * The key of the article for the account, which follows it in $followedFeed.
     */
    public static function key(string $article, string $account, string $followedFeed): string
    {
        $aggregator = self::inAggregator($account, $followedFeed);

        return <<<SQL
            CASE WHEN {$article}.target_key IS NOT NULL AND {$aggregator}
                THEN {$article}.target_key ELSE {$article}.address_key END
            SQL;
    }

    /**
     * The copies of the rows of a statement or a table with the columns account_article_id, account_id and address_key:
     * account_article_id, article_id, feed_id, followed_feed_id (the feed of the index that the copy shows under),
     * published_at, arrival (the rowid of the article) and original (1 or 0). Each branch reads one index of article.
     */
    public static function of(string $rows): string
    {
        $byAddress = self::byAddress(
            $rows,
            "FROM {$rows} JOIN article AS copy ON copy.address_key = {$rows}.address_key",
            <<<SQL
                {$rows}.account_article_id, copy.article_id, copy.feed_id, copy_feed.feed_id AS followed_feed_id,
                    copy.published_at, copy.rowid AS arrival, 1 - copy.leaves_site AS original
                SQL,
        );
        $byTarget = self::byTarget(
            $rows,
            "FROM {$rows} JOIN article AS copy ON copy.target_key = {$rows}.address_key",
            "{$rows}.account_article_id, copy.article_id, copy.feed_id, copy_feed.feed_id, copy.published_at, copy.rowid, 0",
        );

        return "{$byAddress}\nUNION ALL\n{$byTarget}";
    }

    /**
     * The statement that sets the copy shown, the number of other copies and the feeds of the copies of the rows that
     * $rows selects (columns
     * account_article_id, account_id and address_key). A row whose copies all left the index keeps its copy: the lists
     * hold it out until the account follows one of them again.
     */
    public static function showStatement(string $rows): string
    {
        $copies = self::of('kept');

        return <<<SQL
            WITH kept AS ({$rows}),
            copies AS MATERIALIZED ({$copies}),
            ranked AS (
                SELECT account_article_id, article_id, feed_id, published_at,
                    COUNT(*) OVER row_copies - 1 AS other_copies,
                    ROW_NUMBER() OVER (
                        row_copies
                        ORDER BY original DESC, CASE WHEN original = 1 THEN arrival END, published_at DESC, arrival DESC
                    ) AS position
                FROM copies
                WINDOW row_copies AS (PARTITION BY account_article_id)
            ),
            feeds AS (
                SELECT account_article_id, json_group_array(followed_feed_id) AS copy_feeds FROM (
                    SELECT DISTINCT account_article_id, followed_feed_id FROM copies
                    ORDER BY account_article_id, followed_feed_id
                )
                GROUP BY account_article_id
            )
            UPDATE account_article SET article_id = ranked.article_id, feed_id = ranked.feed_id,
                published_at = ranked.published_at, other_copies = ranked.other_copies,
                copy_feeds = CASE WHEN ranked.other_copies > 0 THEN feeds.copy_feeds END
            FROM ranked JOIN feeds ON feeds.account_article_id = ranked.account_article_id
            WHERE ranked.account_article_id = account_article.account_article_id AND ranked.position = 1
                AND (
                    account_article.article_id IS NOT ranked.article_id
                    OR account_article.other_copies IS NOT ranked.other_copies
                    OR account_article.copy_feeds IS NOT CASE WHEN ranked.other_copies > 0 THEN feeds.copy_feeds END
                )
            SQL;
    }

    /**
     * The copies that come with the article "copy" in $from and whose key is the key of their address.
     */
    private static function byAddress(string $rows, string $from, string $columns): string
    {
        $aggregator = self::inAggregator("{$rows}.account_id", 'copy_feed.feed_id');

        return self::copies($rows, $from, $columns, "NOT (copy.target_key IS NOT NULL AND {$aggregator})");
    }

    /**
     * The copies that come with the article "copy" in $from and whose key is the key of their target.
     */
    private static function byTarget(string $rows, string $from, string $columns): string
    {
        $aggregator = self::inAggregator("{$rows}.account_id", 'copy_feed.feed_id');

        return self::copies($rows, $from, $columns, $aggregator);
    }

    private static function copies(string $rows, string $from, string $columns, string $key): string
    {
        $followed = self::followedFeed("{$rows}.account_id", 'copy.feed_id');

        return <<<SQL
            SELECT {$columns}
            {$from}
            JOIN account_feed AS copy_feed ON copy_feed.account_id = {$rows}.account_id AND copy_feed.feed_id = {$followed}
            WHERE {$key}
            SQL;
    }
}
