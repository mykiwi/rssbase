<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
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
        $parameters = ['ids' => array_map(static fn(Uuid $id): string => $id->toBinary(), $ids)];
        $types = ['ids' => ArrayParameterType::BINARY];
        $added = $this->connection->fetchFirstColumn(<<<SQL
            INSERT INTO account_article (account_id, address_key, article_id, feed_id, published_at, arrival, unread)
            SELECT account_feed.account_id, {$key}, article.article_id, article.feed_id, article.published_at,
                article.rowid, 1
            FROM article JOIN account_feed ON account_feed.feed_id = article.feed_id
            WHERE article.article_id IN (:ids) AND account_feed.skips_backlog = 0
            ON CONFLICT (account_id, address_key) DO UPDATE SET unread = account_article.read_at IS NULL,
                before_subscription = 0
            RETURNING account_article_id
            SQL, $parameters, $types);
        // The accounts that skip the backlog of the feed, and those that follow it as an old address, get no new row:
        // their rows of the same keys show the new copy all the same.
        $joined = $this->connection->fetchFirstColumn(<<<SQL
            WITH viewer AS (
                SELECT account_feed.account_id, account_feed.feed_id, article.article_id FROM article
                JOIN account_feed ON account_feed.feed_id = article.feed_id
                WHERE article.article_id IN (:ids) AND account_feed.skips_backlog = 1
                UNION ALL
                SELECT moved_feed.account_id, moved_feed.to_feed_id, article.article_id FROM article
                JOIN moved_feed ON moved_feed.from_feed_id = article.feed_id
                WHERE article.article_id IN (:ids)
            )
            SELECT account_article.account_article_id FROM viewer
            JOIN article ON article.article_id = viewer.article_id
            JOIN account_feed ON account_feed.account_id = viewer.account_id AND account_feed.feed_id = viewer.feed_id
            JOIN account_article ON account_article.account_id = account_feed.account_id
                AND account_article.address_key = {$key}
            SQL, $parameters, $types);
        $this->show([...$added, ...$joined]);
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
            ON CONFLICT (account_id, address_key) DO UPDATE SET unread = account_article.read_at IS NULL,
                before_subscription = 0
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

    /**
     * The feeds entered or left the index of the account, or one of them moved: the rows of the keys of their articles,
     * and of the articles of their old addresses, show again their copies. A row whose copies all left keeps its state,
     * out of the lists, and takes the key of its copy when the copy comes back under another key.
     *
     * @param list<string> $feedKeys
     */
    public function refreshFeeds(Did $did, array $feedKeys): void
    {
        if ([] === $feedKeys) {
            return;
        }

        $changed = <<<'SQL'
            changed AS (
                SELECT feed.feed_id FROM feed WHERE feed.record_key IN (:keys)
                UNION
                SELECT moved_feed.from_feed_id FROM account
                JOIN moved_feed ON moved_feed.account_id = account.account_id
                JOIN feed ON feed.feed_id = moved_feed.to_feed_id
                WHERE account.did = :did AND feed.record_key IN (:keys)
            )
            SQL;
        $parameters = ['did' => $did->value, 'keys' => $feedKeys];
        $types = ['keys' => ArrayParameterType::STRING];

        // A row whose copy shown is followed again under another key, as a feed of "aggregator" that comes back out
        // of the category, takes that key (rekey()): its line would come back with a key that no action reaches. The
        // unary plus keeps SQLite on the index of the articles: 20 ms for a feed of 8,000 articles, where the rows of
        // the account read one by one took 600 ms.
        $key = ArticleCopy::key('article', 'account.account_id', 'account_feed.feed_id');
        $followed = ArticleCopy::followedFeed('account.account_id', 'article.feed_id');
        $this->rekey(<<<SQL
            WITH {$changed}
            SELECT account_article.account_id, account_article.article_id, account_article.address_key, {$key}
            FROM account
            JOIN changed
            JOIN article ON article.feed_id = changed.feed_id
            JOIN account_article ON account_article.article_id = article.article_id
                AND +account_article.account_id = account.account_id
            JOIN account_feed ON account_feed.account_id = account.account_id AND account_feed.feed_id = {$followed}
            WHERE account.did = :did AND {$key} IS NOT account_article.address_key
            SQL, $parameters, $types);

        $this->show($this->connection->fetchFirstColumn(<<<SQL
            WITH {$changed},
            article_keys AS (
                SELECT article.address_key AS address_key FROM changed JOIN article ON article.feed_id = changed.feed_id
                UNION
                SELECT article.target_key FROM changed JOIN article ON article.feed_id = changed.feed_id
                WHERE article.target_key IS NOT NULL
            )
            SELECT account_article.account_article_id FROM account
            JOIN account_article ON account_article.account_id = account.account_id
            WHERE account.did = :did AND account_article.address_key IN (SELECT address_key FROM article_keys)
            SQL, $parameters, $types));
    }

    /**
     * The account put these feeds in the category "aggregator", or took them out of it: the entries that relay an
     * article change their key (ArticleCopy), and their state goes with them (rekey()).
     *
     * @param list<string> $into    the keys of the feeds put in the category
     * @param list<string> $outOf   the keys of the feeds taken out of it
     */
    public function recategorize(Did $did, array $into, array $outOf): void
    {
        if ([] === $into && [] === $outOf) {
            return;
        }

        $articles = <<<'SQL'
            SELECT account.account_id, feed.record_key, article.article_id, article.address_key, article.target_key
            FROM account
            JOIN feed ON feed.record_key IN (:keys)
            JOIN article ON article.feed_id = feed.feed_id
            WHERE account.did = :did AND article.target_key IS NOT NULL
            UNION ALL
            SELECT account.account_id, feed.record_key, article.article_id, article.address_key, article.target_key
            FROM account
            JOIN feed ON feed.record_key IN (:keys)
            JOIN moved_feed ON moved_feed.account_id = account.account_id AND moved_feed.to_feed_id = feed.feed_id
            JOIN article ON article.feed_id = moved_feed.from_feed_id
            WHERE account.did = :did AND article.target_key IS NOT NULL
            SQL;
        $this->rekey(<<<SQL
            SELECT account_id, article_id,
                CASE WHEN record_key IN (:into) THEN address_key ELSE target_key END,
                CASE WHEN record_key IN (:into) THEN target_key ELSE address_key END
            FROM ({$articles})
            SQL, [
            'did' => $did->value,
            'keys' => [...$into, ...$outOf],
            'into' => $into,
        ], ['keys' => ArrayParameterType::STRING, 'into' => ArrayParameterType::STRING]);
    }

    /**
     * The address, the target or the site of these entries changed: for the accounts that follow them, an entry whose
     * key changed takes its state to its new key (rekey()), and the rows of its keys show again their copies, as an
     * original may have become a relay.
     *
     * @param list<array{Uuid, string, ?string}> $entries the article of each entry, and the keys of its address and of
     *                                                    its target before the change
     */
    public function rekeyEntries(array $entries): void
    {
        if ([] === $entries) {
            return;
        }

        $old = ArticleCopy::inAggregator('account_feed.account_id', 'account_feed.feed_id');
        $new = ArticleCopy::key('article', 'account_feed.account_id', 'account_feed.feed_id');
        $this->rekey(
            <<<SQL
                WITH changed AS MATERIALIZED (
                    SELECT unhex(value ->> '$[0]') AS article_id, unhex(value ->> '$[1]') AS address_key,
                        unhex(value ->> '$[2]') AS target_key
                    FROM json_each(:entries)
                ),
                follower AS (
                    SELECT account_feed.account_id, account_feed.feed_id, changed.article_id, changed.address_key,
                        changed.target_key
                    FROM changed
                    JOIN article ON article.article_id = changed.article_id
                    JOIN account_feed ON account_feed.feed_id = article.feed_id
                    UNION ALL
                    SELECT moved_feed.account_id, moved_feed.to_feed_id, changed.article_id, changed.address_key,
                        changed.target_key
                    FROM changed
                    JOIN article ON article.article_id = changed.article_id
                    JOIN moved_feed ON moved_feed.from_feed_id = article.feed_id
                )
                SELECT account_feed.account_id, article.article_id,
                    CASE WHEN follower.target_key IS NOT NULL AND {$old}
                        THEN follower.target_key ELSE follower.address_key END,
                    {$new}
                FROM follower
                JOIN article ON article.article_id = follower.article_id
                JOIN account_feed ON account_feed.account_id = follower.account_id
                    AND account_feed.feed_id = follower.feed_id
                SQL,
            ['entries' => json_encode(
                array_map(static fn(array $entry): array => [
                    bin2hex($entry[0]->toBinary()),
                    bin2hex($entry[1]),
                    null === $entry[2] ? null : bin2hex($entry[2]),
                ], $entries),
                \JSON_THROW_ON_ERROR,
            )],
        );
    }

    /**
     * The articles of these feeds are about to be erased: the rows that show one of them show another copy, and those
     * that have none go.
     *
     * @param string               $feedIds    a statement that selects the ids of the feeds
     * @param array<string, mixed> $parameters
     * @param array<string, ArrayParameterType|ParameterType|string> $types
     */
    public function forget(string $feedIds, array $parameters, array $types): void
    {
        $shown = "SELECT account_article_id FROM account_article WHERE article_id IN (SELECT article_id FROM article WHERE feed_id IN ({$feedIds}))";
        $this->show($this->connection->fetchFirstColumn($shown, $parameters, $types));
        $this->connection->executeStatement(
            "DELETE FROM account_article WHERE account_article_id IN ({$shown})",
            $parameters,
            $types,
        );
    }

    /**
     * Moves the state of the rows of the old keys of these copies to their new keys, a copy of it when the old row
     * keeps other copies: read wins over unread, each date keeps the oldest one, and the merge is from before the
     * subscription only when both rows were. Then the rows of both keys show their copies again, and an old row whose
     * last copy left goes.
     *
     * @param string               $changes    a statement that selects, for each account and copy, the account, the
     *                                         article, the old key and the new key
     * @param array<string, mixed> $parameters
     * @param array<string, ArrayParameterType|ParameterType|string> $types
     */
    private function rekey(string $changes, array $parameters, array $types = []): void
    {
        $connection = $this->connection;
        $connection->transactional(function () use ($connection, $changes, $parameters, $types): void {
            $connection->executeStatement(<<<'SQL'
                CREATE TEMPORARY TABLE IF NOT EXISTS key_change (
                    account_id INTEGER NOT NULL, article_id BLOB NOT NULL, old_key BLOB, new_key BLOB NOT NULL
                )
                SQL);
            $connection->executeStatement('DELETE FROM temp.key_change');
            $connection->executeStatement(
                "INSERT INTO temp.key_change (account_id, article_id, old_key, new_key) {$changes}",
                $parameters,
                $types,
            );
            $connection->executeStatement(<<<'SQL'
                INSERT INTO account_article (
                    account_id, address_key, article_id, feed_id, published_at, arrival, unread, read_at, favorite_at,
                    later_at, before_subscription
                )
                SELECT change.account_id, change.new_key, article.article_id, article.feed_id, article.published_at,
                    old.arrival, old.unread, old.read_at, old.favorite_at, old.later_at, old.before_subscription
                FROM temp.key_change AS change
                JOIN account_article AS old ON old.account_id = change.account_id AND old.address_key = change.old_key
                JOIN article ON article.article_id = change.article_id
                WHERE change.old_key IS NOT change.new_key
                ON CONFLICT (account_id, address_key) DO UPDATE SET
                    unread = CASE
                        WHEN COALESCE(account_article.read_at, excluded.read_at) IS NOT NULL THEN 0
                        ELSE MAX(account_article.unread, excluded.unread)
                    END,
                    read_at = MIN(
                        COALESCE(account_article.read_at, excluded.read_at),
                        COALESCE(excluded.read_at, account_article.read_at)
                    ),
                    favorite_at = MIN(
                        COALESCE(account_article.favorite_at, excluded.favorite_at),
                        COALESCE(excluded.favorite_at, account_article.favorite_at)
                    ),
                    later_at = MIN(
                        COALESCE(account_article.later_at, excluded.later_at),
                        COALESCE(excluded.later_at, account_article.later_at)
                    ),
                    before_subscription = MIN(account_article.before_subscription, excluded.before_subscription)
                SQL);
            $this->show($connection->fetchFirstColumn(<<<'SQL'
                SELECT account_article.account_article_id FROM temp.key_change AS change
                JOIN account_article ON account_article.account_id = change.account_id
                    AND account_article.address_key = change.old_key
                UNION
                SELECT account_article.account_article_id FROM temp.key_change AS change
                JOIN account_article ON account_article.account_id = change.account_id
                    AND account_article.address_key = change.new_key
                SQL));
            // A row that still shows the copy that left it found no other copy.
            $connection->executeStatement(<<<'SQL'
                DELETE FROM account_article WHERE account_article_id IN (
                    SELECT account_article.account_article_id FROM temp.key_change AS change
                    JOIN account_article ON account_article.account_id = change.account_id
                        AND account_article.address_key = change.old_key
                        AND account_article.article_id = change.article_id
                    WHERE change.old_key IS NOT change.new_key
                )
                SQL);
        });
    }
}
