<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\ArticleLine;
use App\Article\ArticleTarget;
use App\Article\FeedOfLine;
use App\Article\ListCursor;
use App\Article\ReadingState;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;

/**
 * The pages of a list of articles, which each repository selects in its own table. Without $after, the most recent
 * first, older than $before; with it, the oldest first, newer than $after. One more line than a page tells whether
 * another page follows. A limit of one gives the article next to the cursor.
 *
 * @require-extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository
 */
trait ReadsArticleLines
{
    /**
     * The column of the state of an article for the account (App\Article\ReadingState), in a statement that joins
     * both.
     */
    private const string STATE = <<<'SQL'
        CASE
            WHEN EXISTS (
                SELECT 1 FROM unread_article
                WHERE unread_article.account_id = account.account_id AND unread_article.article_id = article.article_id
            ) THEN 'unread'
            WHEN EXISTS (
                SELECT 1 FROM read_article
                WHERE read_article.account_id = account.account_id AND read_article.article_id = article.article_id
            ) THEN 'read'
            ELSE 'earlier'
        END AS state
        SQL;

    /**
     * The columns of the shelves that keep the article for the account (App\Article\Shelf), in a statement that joins
     * both.
     */
    private const string SHELVES = <<<'SQL'
        EXISTS (
            SELECT 1 FROM shelved_article
            WHERE shelved_article.account_id = account.account_id AND shelved_article.shelf = 'favorites'
                AND shelved_article.article_id = article.article_id
        ) AS favorite,
        EXISTS (
            SELECT 1 FROM shelved_article
            WHERE shelved_article.account_id = account.account_id AND shelved_article.shelf = 'later'
                AND shelved_article.article_id = article.article_id
        ) AS later
        SQL;

    /**
     * The column of the target of an article (App\Article\ArticleTarget), null unless the account puts the feed that
     * it follows in the category "aggregator", in a statement that joins the account and its row of account_feed.
     */
    private static function target(): string
    {
        $category = ArticleTarget::CATEGORY;

        return <<<SQL
            CASE WHEN EXISTS (
                SELECT 1 FROM account_feed_category
                WHERE account_feed_category.account_id = account.account_id
                    AND account_feed_category.folded = '{$category}'
                    AND account_feed_category.feed_id = account_feed.feed_id
            ) THEN article.target_url END AS target_url
            SQL;
    }

    /**
     * The feed of the index of the account under which an article of a feed shows, in a statement that joins the
     * account: the feed itself, or the feed whose address replaced it on the screen "Edit" (App\Entity\MovedFeed).
     * The lists join account_feed on it, and take the name of the feed from that row.
     */
    private static function followedFeed(string $feedId): string
    {
        return <<<SQL
            COALESCE((
                SELECT moved_feed.to_feed_id FROM moved_feed
                WHERE moved_feed.account_id = account.account_id AND moved_feed.from_feed_id = {$feedId}
            ), {$feedId})
            SQL;
    }

    /**
     * The condition that holds out of a list the articles that arrived after it showed (ArrivedArticles), and its
     * parameter. The unary plus keeps SQLite from reading the articles in the order of their rowid: the index that
     * orders the page stays in use, 0.4 ms instead of 8 ms for a page of a feed of 8,000 articles.
     *
     * @return array{string, array{shown_up_to?: int}}
     */
    private static function shownUpTo(?int $shownUpTo): array
    {
        return null === $shownUpTo ? ['', []] : ['AND +article.rowid <= :shown_up_to', ['shown_up_to' => $shownUpTo]];
    }

    /**
     * @param string                                         $table      the table whose date and id order the list
     * @param \Closure(string $place, string $order): string $statement  the SELECT of the columns of a line and its state, with the
     *                                                                   condition of the cursor, the ORDER BY, then
     *                                                                   its LIMIT
     * @param array<string, mixed>                           $parameters
     *
     * @return list<ArticleLine>
     */
    private function pageOf(
        string $table,
        \Closure $statement,
        array $parameters,
        ?ListCursor $before,
        ?ListCursor $after,
    ): array {
        $newer = null !== $after;
        $cursor = $after ?? $before;
        $direction = $newer ? 'ASC' : 'DESC';
        $place = null === $cursor
            ? ''
            : \sprintf('AND (%1$s.published_at, %1$s.article_id) %2$s (:at, :id)', $table, $newer ? '>' : '<');
        $order = "ORDER BY {$table}.published_at {$direction}, {$table}.article_id {$direction}";

        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                $statement($place, $order),
                null === $cursor
                    ? $parameters
                    : [...$parameters, 'at' => $cursor->publishedAt, 'id' => $cursor->id->toBinary()],
                [
                    'at' => Types::DATETIME_IMMUTABLE,
                    'id' => ParameterType::BINARY,
                    'shown_up_to' => ParameterType::INTEGER,
                ],
            );

        return array_map(self::line(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function line(array $row): ArticleLine
    {
        /** @var array{article_id: string, title: string, url: ?string, target_url: ?string, published_at: string, reading_minutes: ?int, record_key: string, feed_title: string, icon_url: ?string, feed_site: string, state: string, favorite: int, later: int} $row */
        return new ArticleLine(
            new ListCursor(
                new \DateTimeImmutable($row['published_at'], new \DateTimeZone('UTC')),
                Uuid::fromBinary($row['article_id']),
            ),
            $row['title'],
            $row['url'],
            $row['target_url'],
            $row['reading_minutes'],
            new FeedOfLine($row['record_key'], $row['feed_title'], $row['icon_url'], $row['feed_site']),
            ReadingState::from($row['state']),
            1 === $row['favorite'],
            1 === $row['later'],
        );
    }
}
