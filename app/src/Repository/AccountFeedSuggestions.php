<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Subscription\Suggestion\SuggestionState;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/**
 * The categories suggested to an account for each of its feeds, on the row of the feed in its index (account_feed): they
 * go with it, when the account unsubscribes, changes the address of the feed or stops coming.
 */
final readonly class AccountFeedSuggestions
{
    /**
     * The row of a feed in the index of an account.
     */
    private const string ROW = <<<'SQL'
        account_id = (SELECT account_id FROM account WHERE did = :did)
        AND feed_id = (SELECT feed_id FROM feed WHERE record_key = :key)
        SQL;

    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @return ?SuggestionState null when the account does not follow the feed
     */
    public function state(Did $did, string $feedKey): ?SuggestionState
    {
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT account_feed.suggested_categories, account_feed.categories_suggested_at,
                    account_feed.category_search_at,
                    EXISTS (SELECT 1 FROM article WHERE article.feed_id = account_feed.feed_id) AS has_articles,
                    (
                        SELECT COUNT(*) FROM account_feed_category
                        WHERE account_feed_category.account_id = account_feed.account_id
                            AND account_feed_category.feed_id = account_feed.feed_id
                    ) AS categories
                FROM account
                JOIN account_feed ON account_feed.account_id = account.account_id
                JOIN feed ON feed.feed_id = account_feed.feed_id
                WHERE account.did = :did AND feed.record_key = :key
                SQL,
            ['did' => $did->value, 'key' => $feedKey],
        );
        if (false === $row) {
            return null;
        }

        /** @var array{suggested_categories: ?string, categories_suggested_at: ?string, category_search_at: ?string, has_articles: int, categories: int} $row */
        /** @var ?list<string> $names */
        $names = null === $row['suggested_categories']
            ? null
            : json_decode($row['suggested_categories'], associative: true, flags: \JSON_THROW_ON_ERROR);

        return new SuggestionState(
            $names,
            self::date($row['categories_suggested_at']),
            self::date($row['category_search_at']),
            1 === (int) $row['has_articles'],
            (int) $row['categories'],
        );
    }

    /**
     * Takes the search of the categories of a feed, unless one is under way or its suggestions still serve. Two pages
     * that ask at the same time take it once.
     */
    public function takeSearch(Did $did, string $feedKey, \DateTimeImmutable $now): bool
    {
        return 0 < $this->connection->executeStatement(
            'UPDATE account_feed SET category_search_at = :now WHERE ' . self::ROW . <<<'SQL'
                 AND (category_search_at IS NULL OR category_search_at <= :expired)
                AND (categories_suggested_at IS NULL OR categories_suggested_at <= :outdated)
                SQL,
            [
                'now' => $now,
                'did' => $did->value,
                'key' => $feedKey,
                'expired' => SuggestionState::expired($now),
                'outdated' => SuggestionState::outdated($now),
            ],
            [
                'now' => Types::DATETIME_IMMUTABLE,
                'expired' => Types::DATETIME_IMMUTABLE,
                'outdated' => Types::DATETIME_IMMUTABLE,
            ],
        );
    }

    /**
     * Keeps the result of a search. The account may have left the feed meanwhile: nothing is kept then.
     *
     * @param list<string> $names
     */
    public function save(Did $did, string $feedKey, array $names, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE account_feed SET suggested_categories = :names, categories_suggested_at = :now,'
            . ' category_search_at = NULL WHERE '
            . self::ROW,
            ['names' => $names, 'now' => $now, 'did' => $did->value, 'key' => $feedKey],
            ['names' => Types::JSON, 'now' => Types::DATETIME_IMMUTABLE],
        );
    }

    /**
     * The search failed: the next one may start at once. A search taken since, after the delay of this one, goes on.
     *
     * @param \DateTimeImmutable $searchedAt when the search that failed was taken
     */
    public function abandonSearch(Did $did, string $feedKey, \DateTimeImmutable $searchedAt): void
    {
        $this->connection->executeStatement(
            'UPDATE account_feed SET category_search_at = NULL WHERE '
            . self::ROW
            . ' AND category_search_at <= :searched',
            ['did' => $did->value, 'key' => $feedKey, 'searched' => $searchedAt],
            ['searched' => Types::DATETIME_IMMUTABLE],
        );
    }

    public function eraseOutdated(\DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(<<<'SQL'
            UPDATE account_feed SET suggested_categories = NULL, categories_suggested_at = NULL
            WHERE categories_suggested_at <= :outdated
            SQL, ['outdated' => SuggestionState::outdated($now)], ['outdated' => Types::DATETIME_IMMUTABLE]);
    }

    private static function date(?string $column): ?\DateTimeImmutable
    {
        return null === $column ? null : new \DateTimeImmutable($column);
    }
}
