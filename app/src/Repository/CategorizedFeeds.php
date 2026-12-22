<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Subscription\Place;
use App\Subscription\Suggestion\FeedToCategorize;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * The feeds of an account and its categories, as the suggestions of categories read them: what the language model may
 * know of them, and what RssBase compares with its answer.
 */
final readonly class CategorizedFeeds
{
    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @param int $articles   the last articles whose titles are read
     * @param int $categories the categories read at most
     *
     * @return ?FeedToCategorize null when the account does not follow the feed
     */
    public function findToCategorize(Did $did, string $feedKey, int $articles, int $categories): ?FeedToCategorize
    {
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT account_feed.account_id, feed.feed_id, feed.title, feed.site_url FROM account
                JOIN account_feed ON account_feed.account_id = account.account_id
                JOIN feed ON feed.feed_id = account_feed.feed_id
                WHERE account.did = :did AND feed.record_key = :key
                SQL,
            ['did' => $did->value, 'key' => $feedKey],
        );
        if (false === $row) {
            return null;
        }

        /** @var array{account_id: int, feed_id: int, title: ?string, site_url: ?string} $row */
        /** @var list<string> $titles */
        $titles = $this->connection->fetchFirstColumn(
            'SELECT title FROM article WHERE feed_id = :feed ORDER BY published_at DESC, article_id DESC LIMIT :limit',
            ['feed' => $row['feed_id'], 'limit' => $articles],
            ['limit' => ParameterType::INTEGER],
        );
        $sent = $this->categoriesToSend($row['account_id'], $row['feed_id'], $categories);

        return new FeedToCategorize(
            $row['title'],
            $row['site_url'],
            $titles,
            array_column($sent, 'name'),
            array_column(array_filter($sent, static fn(array $category): bool => 1 === $category['is_set']), 'name'),
        );
    }

    /**
     * The categories of the account, those of its private subscriptions too, for RssBase alone: the model gets those of
     * findToCategorize().
     *
     * @return array<array-key, string> the name of each category by its folded form
     */
    public function categoriesOf(Did $did): array
    {
        /** @var array<array-key, string> */
        return $this->connection->fetchAllKeyValue(
            <<<'SQL'
                SELECT account_feed_category.folded, MIN(account_feed_category.name) FROM account
                JOIN account_feed_category ON account_feed_category.account_id = account.account_id
                WHERE account.did = :did
                GROUP BY account_feed_category.folded
                SQL,
            ['did' => $did->value],
        );
    }

    /**
     * The folded names of the categories that the subscription has.
     *
     * @return list<string>
     */
    public function categoriesSetOn(Did $did, string $feedKey): array
    {
        /** @var list<string> */
        return $this->connection->fetchFirstColumn(
            <<<'SQL'
                SELECT folded FROM account_feed_category
                WHERE account_id = (SELECT account_id FROM account WHERE did = :did)
                AND feed_id = (SELECT feed_id FROM feed WHERE record_key = :key)
                SQL,
            ['did' => $did->value, 'key' => $feedKey],
        );
    }

    /**
     * A category that only other private subscriptions have never leaves RssBase, nor its spelling there, nor their
     * number. Those of the subscription come first: they are sent whatever the number of the others.
     *
     * @return list<array{name: string, is_set: int}>
     */
    private function categoriesToSend(int $account, int $feed, int $limit): array
    {
        /** @var list<array{name: string, is_set: int}> */
        return $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT MIN(category.name) AS name, MAX(category.feed_id = :feed) AS is_set
            FROM account_feed_category AS category
            JOIN account_feed ON account_feed.account_id = category.account_id
                AND account_feed.feed_id = category.feed_id
            WHERE category.account_id = :account
                AND (account_feed.place = :public OR category.feed_id = :feed)
            GROUP BY category.folded
            ORDER BY is_set DESC, COUNT(*) DESC, category.folded
            LIMIT :limit
            SQL, [
            'account' => $account,
            'feed' => $feed,
            'public' => Place::Repository->value,
            'limit' => $limit,
        ], ['account' => ParameterType::INTEGER, 'feed' => ParameterType::INTEGER, 'limit' => ParameterType::INTEGER]);
    }
}
