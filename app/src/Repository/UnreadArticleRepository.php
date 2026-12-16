<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\ArticleLine;
use App\Article\ArticlePage;
use App\Article\ListCursor;
use App\AtProto\Identity\Did;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * The unread articles of an account, one line for all the copies of an article (account_article). The rows of a feed
 * that the account left stay, out of the lists and the counts.
 */
final readonly class UnreadArticleRepository
{
    use ReadsArticleLines;

    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * A page of the unread articles of the account (ReadsArticleLines). The list of a category keeps the articles of
     * which a copy is in a feed of the category, on the line that "Articles" shows.
     *
     * @param ?int    $shownUpTo the last article that the list holds (ArrivedArticles), null for all
     * @param ?string $category  the folded name of the category whose feeds the list keeps, null for all
     *
     * @return list<ArticleLine>
     */
    // The bounds of a page, as every list takes them, then the last article that the list holds and its category.
    // @mago-expect lint:excessive-parameter-list
    public function findLines(
        Did $did,
        ?ListCursor $before,
        ?ListCursor $after,
        int $limit = ArticlePage::SIZE + 1,
        ?int $shownUpTo = null,
        ?string $category = null,
    ): array {
        $state = self::state('account_article');
        $relayed = self::relayed();
        $followed = self::followedFeed('account_article.feed_id');
        [$arrived, $arrival] = self::shownUpTo($shownUpTo, 'account_article.arrival');
        [$inCategory, $categoryParameter] = null === $category
            ? ['', []]
            : [
                <<<'SQL'
                    AND (
                        EXISTS (
                            SELECT 1 FROM account_feed_category
                            WHERE account_feed_category.account_id = account_article.account_id
                                AND account_feed_category.feed_id = account_feed.feed_id
                                AND account_feed_category.folded = :category
                        )
                        OR account_article.other_copies > 0 AND EXISTS (
                            SELECT 1 FROM json_each(account_article.copy_feeds) AS copy_feed
                            CROSS JOIN account_feed_category
                                ON account_feed_category.account_id = account_article.account_id
                                AND account_feed_category.feed_id = copy_feed.value
                                AND account_feed_category.folded = :category
                        )
                    )
                    SQL,
                ['category' => $category],
            ];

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
            WHERE account.did = :did AND account_article.unread = 1 {$place} {$arrived} {$inCategory}
            {$order} LIMIT {$limit}
            SQL, ['did' => $did->value, ...$arrival, ...$categoryParameter], $before, $after);
    }

    /**
     * The unread articles of the account in the feeds that it follows, counted up to the cap: the count stops there.
     */
    public function countOf(Did $did, int $cap): int
    {
        $followed = self::followedFeed('account_article.feed_id');

        return (int) $this->connection->fetchOne(<<<SQL
            SELECT COUNT(*) FROM (
                SELECT 1 FROM account
                JOIN account_article ON account_article.account_id = account.account_id
                JOIN account_feed ON account_feed.account_id = account.account_id
                    AND account_feed.feed_id = {$followed}
                WHERE account.did = :did AND account_article.unread = 1
                LIMIT :cap
            )
            SQL, ['did' => $did->value, 'cap' => $cap], ['cap' => ParameterType::INTEGER]);
    }

    /**
     * One count per feed of the index: each feed counts its copy of an unread article, as its page shows it, so that
     * the counts of the feeds may add up to more than the total. The copy shown counts through the range of the feed
     * in the index of the unread rows, with those of its old addresses: 4 ms for 100,000 unread articles, where a
     * GROUP BY of the rows took 160 ms. The other copies come from the feeds of the copies that the row keeps.
     *
     * @return array<string, int> the unread articles of each feed that the account follows, by the key of the feed
     */
    public function countByFeed(Did $did): array
    {
        $shownFeed = ArticleCopy::followedFeed('account_article.account_id', 'account_article.feed_id');

        /** @var array<string, int> */
        return $this->connection->fetchAllKeyValue(
            <<<SQL
                WITH elsewhere AS (
                    SELECT copy_feed.value AS feed_id, COUNT(*) AS unread
                    FROM account
                    CROSS JOIN account_article ON account_article.account_id = account.account_id
                    CROSS JOIN json_each(account_article.copy_feeds) AS copy_feed
                    WHERE account.did = :did AND account_article.unread = 1 AND account_article.other_copies > 0
                        AND copy_feed.value IS NOT {$shownFeed}
                    GROUP BY copy_feed.value
                )
                SELECT feed.record_key, (
                    SELECT COUNT(*) FROM account_article
                    WHERE account_article.account_id = account.account_id
                        AND account_article.feed_id = account_feed.feed_id AND account_article.unread = 1
                ) + (
                    SELECT COUNT(*) FROM account_article
                    WHERE account_article.account_id = account.account_id AND account_article.unread = 1
                        AND account_article.feed_id IN (
                            SELECT moved_feed.from_feed_id FROM moved_feed
                            WHERE moved_feed.account_id = account.account_id
                                AND moved_feed.to_feed_id = account_feed.feed_id
                        )
                ) + COALESCE(elsewhere.unread, 0)
                FROM account
                JOIN account_feed ON account_feed.account_id = account.account_id
                JOIN feed ON feed.feed_id = account_feed.feed_id
                LEFT JOIN elsewhere ON elsewhere.feed_id = account_feed.feed_id
                WHERE account.did = :did
                SQL,
            ['did' => $did->value],
        );
    }

    private function connection(): Connection
    {
        return $this->connection;
    }
}
