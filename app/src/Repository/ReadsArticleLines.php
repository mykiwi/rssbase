<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\ArticleLine;
use App\Article\FeedOfLine;
use App\Article\ListCursor;
use App\Article\ReadingState;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;

/**
 * The pages of a list of articles, which each repository selects in its own table. Without $after, the most recent
 * first, older than $before; with it, the oldest first, newer than $after. One more line than a page tells whether
 * another page follows. A limit of one gives the article next to the cursor.
 */
trait ReadsArticleLines
{
    /**
     * The columns of the state of an article for the account (App\Article\ReadingState) and of the shelves that keep
     * it (App\Article\Shelf), from its row of account_article, which a LEFT JOIN may leave null: the article then came
     * before the subscription.
     */
    private static function state(string $row): string
    {
        return <<<SQL
            CASE WHEN {$row}.unread = 1 THEN 'unread' WHEN {$row}.read_at IS NOT NULL THEN 'read' ELSE 'earlier' END
                AS state,
            {$row}.favorite_at IS NOT NULL AS favorite, {$row}.later_at IS NOT NULL AS later
            SQL;
    }

    /**
     * The row of account_article of an article for the account, in a statement that joins both and the row of
     * account_feed of the feed that the account follows it in.
     */
    private static function stateOfArticle(): string
    {
        $key = ArticleCopy::key('article', 'account.account_id', 'account_feed.feed_id');

        return <<<SQL
            LEFT JOIN account_article AS article_state ON article_state.account_id = account.account_id
                AND article_state.address_key = {$key}
            SQL;
    }

    /**
     * The columns that a line shows only to an account that puts the feed that it follows in the category
     * "aggregator", null otherwise, in a statement that joins the account and its row of account_feed: the target of
     * the article (App\Article\ArticleTarget), and the feeds that its page announces (App\Feed\Announced\).
     */
    private static function relayed(): string
    {
        $aggregator = ArticleCopy::inAggregator('account.account_id', 'account_feed.feed_id');

        return <<<SQL
            CASE WHEN {$aggregator} THEN article.target_url END AS target_url,
                CASE WHEN {$aggregator} THEN article.announced_feeds END AS announced_feeds
            SQL;
    }

    /**
     * The feed of the index of the account under which an article of a feed shows, in a statement that joins the
     * account (ArticleCopy::followedFeed()). The lists join account_feed on it, and take the name of the feed from
     * that row.
     */
    private static function followedFeed(string $feedId): string
    {
        return ArticleCopy::followedFeed('account.account_id', $feedId);
    }

    /**
     * The condition that holds out of a list the articles that arrived after it showed (ArrivedArticles), and its
     * parameter.
     *
     * @param string $arrival the rowid of the article, or the arrival of a row of account_article. The unary plus
     *                        keeps SQLite from reading the articles in the order of their rowid: the index that orders
     *                        the page stays in use, 0.4 ms instead of 8 ms for a page of a feed of 8,000 articles.
     *
     * @return array{string, array{shown_up_to?: int}}
     */
    private static function shownUpTo(?int $shownUpTo, string $arrival): array
    {
        return null === $shownUpTo ? ['', []] : ["AND +{$arrival} <= :shown_up_to", ['shown_up_to' => $shownUpTo]];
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

        $rows = $this->connection()->fetchAllAssociative(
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

    abstract private function connection(): Connection;

    /**
     * @param array<string, mixed> $row
     */
    private static function line(array $row): ArticleLine
    {
        /** @var array{article_id: string, title: string, url: ?string, target_url: ?string, announced_feeds: ?string, published_at: string, reading_minutes: ?int, record_key: string, feed_title: string, icon_url: ?string, feed_site: string, state: string, favorite: int, later: int, other_copies?: int} $row */
        /** @var ?list<array{url: string, title: string}> $announced */
        $announced = null === $row['announced_feeds']
            ? null
            : json_decode($row['announced_feeds'], associative: true, flags: \JSON_THROW_ON_ERROR);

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
            $row['other_copies'] ?? 0,
            $announced,
        );
    }
}
