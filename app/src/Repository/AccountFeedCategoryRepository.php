<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Entity\AccountFeedCategory;
use App\Subscription\CategoryName;
use App\Subscription\Place;
use App\Subscription\Subscription;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The index of the categories of the feeds that each account follows, written with the rows of account_feed. SQLite
 * does not enforce the foreign keys: the rows of a feed that leaves the index are deleted here, explicitly.
 *
 * @extends ServiceEntityRepository<AccountFeedCategory>
 */
final class AccountFeedCategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AccountFeedCategory::class);
    }

    /**
     * @return array<string, list<string>> the names of each feed of the index, by the key of the feed, in the order of
     *                                     their folded forms
     */
    public function namesOf(Did $did): array
    {
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<'SQL'
                    SELECT feed.record_key, account_feed_category.name FROM account
                    JOIN account_feed_category ON account_feed_category.account_id = account.account_id
                    JOIN feed ON feed.feed_id = account_feed_category.feed_id
                    WHERE account.did = :did
                    ORDER BY account_feed_category.feed_id, account_feed_category.folded
                    SQL,
                ['did' => $did->value],
            );

        $names = [];
        foreach ($rows as $row) {
            /** @var array{record_key: string, name: string} $row */
            $names[$row['record_key']][] = $row['name'];
        }

        return $names;
    }

    /**
     * @param string $folded the folded form of the name (App\Subscription\CategoryName::fold())
     *
     * @return ?string the name of the category of the account, null when none of its feeds has it
     */
    public function nameOf(Did $did, string $folded): ?string
    {
        $name = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne(
                <<<'SQL'
                    SELECT MIN(account_feed_category.name) FROM account
                    JOIN account_feed_category ON account_feed_category.account_id = account.account_id
                    WHERE account.did = :did AND account_feed_category.folded = :folded
                    SQL,
                ['did' => $did->value, 'folded' => $folded],
            );

        return \is_string($name) ? $name : null;
    }

    /**
     * Whether an account puts the feed in this category. The index holds the accounts seen in the last 30 days
     * (removeAbsentSince).
     *
     * @param string $folded the folded form of the name (App\Subscription\CategoryName::fold())
     */
    public function hasFeedIn(int $feedId, string $folded): bool
    {
        return false !== $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne('SELECT 1 FROM account_feed_category WHERE folded = :folded AND feed_id = :feed LIMIT 1', [
                'folded' => $folded,
                'feed' => $feedId,
            ]);
    }

    /**
     * The feeds of the index of the account that have this category, in this place or in any.
     */
    public function countFeeds(Did $did, string $folded, ?Place $place = null): int
    {
        return (int) $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne(
                <<<'SQL'
                    SELECT COUNT(*) FROM account
                    JOIN account_feed_category ON account_feed_category.account_id = account.account_id
                    JOIN account_feed ON account_feed.account_id = account_feed_category.account_id
                        AND account_feed.feed_id = account_feed_category.feed_id
                    WHERE account.did = :did AND account_feed_category.folded = :folded
                        AND (:place IS NULL OR account_feed.place = :place)
                    SQL,
                ['did' => $did->value, 'folded' => $folded, 'place' => $place?->value],
            );
    }

    /**
     * The categories of the account, each with its unread articles, those of the old addresses of its feeds included
     * (App\Entity\MovedFeed). An article counts once in each category that has one of its copies, shown or not
     * (ArticleCopy). Two spellings of one category, which other clients may write, show as the first one in the
     * order of the bytes.
     *
     * @return list<array{name: string, folded: string, unread: int}>
     */
    public function countUnread(Did $did): array
    {
        $shownFeed = ArticleCopy::followedFeed('account_article.account_id', 'account_article.feed_id');
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<SQL
                    WITH elsewhere AS (
                        -- CROSS JOIN keeps this order: the rows of several copies, then the categories of their feeds.
                        SELECT member.folded, COUNT(DISTINCT account_article.account_article_id) AS unread
                        FROM account
                        CROSS JOIN account_article ON account_article.account_id = account.account_id
                        CROSS JOIN json_each(account_article.copy_feeds) AS copy_feed
                        CROSS JOIN account_feed_category AS member ON member.account_id = account_article.account_id
                            AND member.feed_id = copy_feed.value
                        WHERE account.did = :did AND account_article.unread = 1 AND account_article.other_copies > 0
                            AND NOT EXISTS (
                                SELECT 1 FROM account_feed_category AS shown
                                WHERE shown.account_id = account_article.account_id AND shown.feed_id = {$shownFeed}
                                    AND shown.folded = member.folded
                            )
                        GROUP BY member.folded
                    )
                    SELECT category.name, category.folded, (
                        SELECT COUNT(*) FROM account_article
                        WHERE account_article.account_id = category.account_id AND account_article.unread = 1
                            AND account_article.feed_id IN (
                                SELECT member.feed_id FROM account_feed_category AS member
                                WHERE member.account_id = category.account_id AND member.folded = category.folded
                            )
                    ) + (
                        SELECT COUNT(*) FROM account_article
                        WHERE account_article.account_id = category.account_id AND account_article.unread = 1
                            AND account_article.feed_id IN (
                                SELECT moved_feed.from_feed_id FROM account_feed_category AS member
                                JOIN moved_feed ON moved_feed.account_id = member.account_id
                                    AND moved_feed.to_feed_id = member.feed_id
                                WHERE member.account_id = category.account_id AND member.folded = category.folded
                            )
                    ) + COALESCE(elsewhere.unread, 0) AS unread
                    FROM (
                        SELECT account_feed_category.account_id, account_feed_category.folded,
                            MIN(account_feed_category.name) AS name
                        FROM account JOIN account_feed_category ON account_feed_category.account_id = account.account_id
                        WHERE account.did = :did
                        GROUP BY account_feed_category.account_id, account_feed_category.folded
                    ) AS category
                    LEFT JOIN elsewhere ON elsewhere.folded = category.folded
                    SQL,
                ['did' => $did->value],
            );

        return array_map(static fn(array $row): array => [
            'name' => (string) $row['name'],
            'folded' => (string) $row['folded'],
            'unread' => (int) $row['unread'],
        ], $rows);
    }

    /**
     * Writes again the categories of the changed subscriptions.
     *
     * @param array<string, Subscription> $changed by the key of the feed
     */
    public function write(Did $did, array $changed): void
    {
        if ([] === $changed) {
            return;
        }

        $this->remove($did, array_map(strval(...), array_keys($changed)));
        $rows = [];
        foreach ($changed as $key => $subscription) {
            foreach ($subscription->categories->names() as $name) {
                $rows[] = [$key, $name, CategoryName::fold($name)];
            }
        }

        $connection = $this->getEntityManager()->getConnection();
        foreach (array_chunk($rows, FeedRepository::ROWS_PER_STATEMENT) as $chunk) {
            // The WHERE ends the SELECT: without it, SQLite would read ON CONFLICT as the constraint of a join.
            $connection->executeStatement(
                'WITH named (record_key, name, folded) AS (VALUES '
                . implode(', ', array_fill(0, \count($chunk), value: '(?, ?, ?)'))
                . <<<'SQL'
                    )
                    INSERT INTO account_feed_category (account_id, feed_id, name, folded)
                    SELECT account.account_id, feed.feed_id, named.name, named.folded
                    FROM named JOIN feed ON feed.record_key = named.record_key, account
                    WHERE account.did = ?
                    ON CONFLICT (account_id, feed_id, folded) DO NOTHING
                    SQL,
                [...array_merge(...$chunk), $did->value],
            );
        }
    }

    /**
     * @param list<string> $keys the keys of the feeds that leave the index of the account
     */
    public function remove(Did $did, array $keys): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                DELETE FROM account_feed_category
                WHERE account_id = (SELECT account_id FROM account WHERE did = :did)
                AND feed_id IN (SELECT feed_id FROM feed WHERE record_key IN (:keys))
                SQL, ['did' => $did->value, 'keys' => $keys], ['keys' => ArrayParameterType::STRING]);
    }

    /**
     * The categories of the feeds that the index of the account holds in this place leave it.
     */
    public function removePlace(Did $did, Place $place): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(
                <<<'SQL'
                    DELETE FROM account_feed_category
                    WHERE account_id = (SELECT account_id FROM account WHERE did = :did)
                    AND feed_id IN (
                        SELECT account_feed.feed_id FROM account_feed
                        WHERE account_feed.account_id = account_feed_category.account_id AND account_feed.place = :place
                    )
                    SQL,
                ['did' => $did->value, 'place' => $place->value],
            );
    }

    public function removeAbsentSince(\DateTimeImmutable $since): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                DELETE FROM account_feed_category WHERE account_id IN (
                    SELECT account_id FROM account WHERE last_seen_at IS NULL OR last_seen_at < :since
                )
                SQL, ['since' => $since], ['since' => Types::DATETIME_IMMUTABLE]);
    }
}
