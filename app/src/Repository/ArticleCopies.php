<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * Keeps the rows of account_article on the copies of their article (ArticleCopy): the row of the key of a copy, the
 * copy shown and the number of other copies.
 */
final readonly class ArticleCopies
{
    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * The new articles of a feed reach every account whose index follows the feed, but an account that imported the
     * feed before any reading of it succeeded (AccountFeed::skipsBacklog()): an article that the account has not read
     * becomes unread, and a read one stays read, whatever copy came first. An account absent for 30 days has no index:
     * it gets the most recent articles when it comes back (addRecentOf).
     *
     * @param list<Uuid> $ids
     */
    public function addArrivals(array $ids): void
    {
        if ([] === $ids) {
            return;
        }

        $key = ArticleCopy::key('article', 'account_feed.account_id', 'account_feed.feed_id');
        $this->show($this->connection->fetchFirstColumn(<<<SQL
            INSERT INTO account_article (account_id, address_key, article_id, feed_id, published_at, arrival, unread)
            SELECT account_feed.account_id, {$key}, article.article_id, article.feed_id, article.published_at,
                article.rowid, 1
            FROM article JOIN account_feed ON account_feed.feed_id = article.feed_id
            WHERE article.article_id IN (:ids) AND account_feed.skips_backlog = 0
            ON CONFLICT (account_id, address_key) DO UPDATE SET unread = account_article.read_at IS NULL
            RETURNING account_article_id
            SQL, ['ids' => array_map(
            static fn(Uuid $id): string => $id->toBinary(),
            $ids,
        )], ['ids' => ArrayParameterType::BINARY]));
    }

    /**
     * The feeds just entered the index of the account: their most recent articles become unread, as many as the last
     * reading of each feed found, as the feed still publishes them. The articles that the account read stay read, and
     * the older ones are neither: they came before the subscription.
     *
     * @param list<string> $feedKeys
     */
    public function addRecentOf(Did $did, array $feedKeys): void
    {
        if ([] === $feedKeys) {
            return;
        }

        $key = ArticleCopy::key('recent', 'account.account_id', 'recent.feed_id');
        $this->show($this->connection->fetchFirstColumn(<<<SQL
            WITH recent AS (
                SELECT article.article_id, article.feed_id, article.published_at, article.rowid AS arrival,
                    article.address_key, article.target_key, feed.entry_count,
                    ROW_NUMBER() OVER (
                        PARTITION BY article.feed_id ORDER BY article.published_at DESC, article.article_id DESC
                    ) AS position
                FROM feed JOIN article ON article.feed_id = feed.feed_id
                WHERE feed.record_key IN (:keys)
            )
            INSERT INTO account_article (account_id, address_key, article_id, feed_id, published_at, arrival, unread)
            SELECT account.account_id, {$key}, recent.article_id, recent.feed_id, recent.published_at,
                recent.arrival, 1
            FROM recent, account
            WHERE account.did = :did AND recent.position <= recent.entry_count
            ON CONFLICT (account_id, address_key) DO UPDATE SET unread = account_article.read_at IS NULL
            RETURNING account_article_id
            SQL, ['keys' => $feedKeys, 'did' => $did->value], ['keys' => ArrayParameterType::STRING]));
    }

    /**
     * Sets the copy shown and the number of other copies of these rows.
     *
     * @param list<mixed> $rows the ids of rows of account_article
     */
    public function show(array $rows): void
    {
        if ([] === $rows) {
            return;
        }

        $this->connection->executeStatement(
            ArticleCopy::showStatement(<<<'SQL'
                SELECT account_article_id, account_id, address_key FROM account_article
                WHERE account_article_id IN (SELECT value FROM json_each(:rows))
                SQL),
            ['rows' => json_encode(array_values($rows), \JSON_THROW_ON_ERROR)],
        );
    }
}
