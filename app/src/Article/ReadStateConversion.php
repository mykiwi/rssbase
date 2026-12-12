<?php

declare(strict_types=1);

namespace App\Article;

use App\Repository\ArticleCopy;

/**
 * The conversion of the read state and the shelves of each account, from the rows of its articles (unread_article,
 * read_article and shelved_article) to the rows of its keys (account_article), and back. The migration that creates
 * account_article runs the statements between the creation of one table and the removal of the others, without the
 * services of the application.
 *
 * The rows of the copies of an article, the articles whose key for the account is the same (App\Repository\ArticleCopy), make one
 * row: read wins over unread, and the date of reading and the dates of the shelves keep the oldest one. The row shows
 * the copy that ArticleCopy chooses. Back, each copy of a row takes its state.
 */
final class ReadStateConversion
{
    /**
     * @return list<string>
     */
    public static function toAddresses(): array
    {
        $key = ArticleCopy::key(
            'article',
            'state.account_id',
            ArticleCopy::followedFeed('state.account_id', 'article.feed_id'),
        );

        return [
            <<<SQL
                WITH state AS (
                    SELECT account_id, article_id, 1 AS unread, NULL AS read_at, NULL AS favorite_at, NULL AS later_at
                    FROM unread_article
                    UNION ALL
                    SELECT account_id, article_id, 0, read_at, NULL, NULL FROM read_article
                    UNION ALL
                    SELECT account_id, article_id, 0, NULL, CASE WHEN shelf = 'favorites' THEN shelved_at END,
                        CASE WHEN shelf = 'later' THEN shelved_at END
                    FROM shelved_article
                ),
                keyed AS (
                    SELECT state.account_id, {$key} AS address_key, article.rowid AS arrival, state.unread,
                        state.read_at, state.favorite_at, state.later_at
                    FROM state JOIN article ON article.article_id = state.article_id
                ),
                merged AS (
                    SELECT account_id, address_key, MIN(arrival) AS arrival,
                        CASE WHEN MAX(read_at) IS NULL THEN MAX(unread) ELSE 0 END AS unread, MIN(read_at) AS read_at,
                        MIN(favorite_at) AS favorite_at, MIN(later_at) AS later_at
                    FROM keyed
                    GROUP BY account_id, address_key
                )
                INSERT INTO account_article (
                    account_id, address_key, article_id, feed_id, published_at, arrival, unread, read_at, favorite_at,
                    later_at
                )
                SELECT merged.account_id, merged.address_key, article.article_id, article.feed_id, article.published_at,
                    merged.arrival, merged.unread, merged.read_at, merged.favorite_at, merged.later_at
                FROM merged JOIN article ON article.rowid = merged.arrival
                SQL,
            // Only a row whose key another article has may show another copy, or count one. The keys that several
            // articles have come from one pass over the indexes of the keys: a probe of the index for each row reads
            // the file at random, 2.8 s instead of 0.2 s for 220,000 rows.
            ArticleCopy::showStatement(<<<'SQL'
                SELECT account_article_id, account_id, address_key FROM account_article
                WHERE address_key IN (
                    SELECT key FROM (
                        SELECT address_key AS key FROM article
                        UNION ALL
                        SELECT target_key FROM article WHERE target_key IS NOT NULL
                    )
                    GROUP BY key HAVING COUNT(*) > 1
                )
                SQL),
        ];
    }

    /**
     * @return list<string>
     */
    public static function toArticles(): array
    {
        $copies = ArticleCopy::of('kept');

        return [
            <<<SQL
                CREATE TEMPORARY TABLE copy_state AS
                WITH kept AS (SELECT account_article_id, account_id, address_key FROM account_article),
                every_copy AS (
                    SELECT account_article_id, article_id, feed_id, published_at FROM ({$copies})
                    UNION
                    SELECT account_article_id, article_id, feed_id, published_at FROM account_article
                )
                SELECT account_article.account_id, every_copy.article_id, every_copy.feed_id, every_copy.published_at,
                    account_article.unread, account_article.read_at, account_article.favorite_at,
                    account_article.later_at
                FROM every_copy JOIN account_article ON account_article.account_article_id = every_copy.account_article_id
                SQL,
            <<<'SQL'
                INSERT OR IGNORE INTO unread_article (account_id, article_id, feed_id, published_at)
                SELECT account_id, article_id, feed_id, published_at FROM copy_state WHERE unread = 1
                SQL,
            <<<'SQL'
                INSERT OR IGNORE INTO read_article (account_id, article_id, feed_id, published_at, read_at)
                SELECT account_id, article_id, feed_id, published_at, read_at FROM copy_state WHERE read_at IS NOT NULL
                SQL,
            <<<'SQL'
                INSERT OR IGNORE INTO shelved_article (account_id, article_id, shelf, feed_id, published_at, shelved_at)
                SELECT account_id, article_id, 'favorites', feed_id, published_at, favorite_at FROM copy_state
                WHERE favorite_at IS NOT NULL
                UNION ALL
                SELECT account_id, article_id, 'later', feed_id, published_at, later_at FROM copy_state
                WHERE later_at IS NOT NULL
                SQL,
            'DROP TABLE copy_state',
        ];
    }
}
