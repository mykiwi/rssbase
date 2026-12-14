<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Entity\Feed;
use App\Subscription\Subscription;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/**
 * The rows of the index of the subscriptions of an account (account_feed), as AccountFeedRepository rebuilds them at a
 * visit and as an import adds them.
 */
final readonly class AccountFeedRows
{
    public function __construct(
        private Connection $connection,
        private FeedRepository $feeds,
        private AccountFeedCategoryRepository $categories,
        private MovedFeedRepository $moves,
        private ArticleCopies $copies,
    ) {}

    /**
     * Writes the rows of the changed subscriptions with their categories, and marks the feeds that one of them follows
     * in private. A feed that the account follows is no old address of another one (MovedFeedRepository). The rows of
     * the read state follow the copies that the feeds bring, and the entries of a followed feed that enters or leaves
     * the category "aggregator" change their key (ArticleCopies).
     *
     * @param array<string, Subscription> $changed by the key of the feed
     */
    public function write(Did $did, array $changed): void
    {
        $keys = array_map(strval(...), array_keys($changed));
        // The aggregators among the feeds already in the index, before their categories change.
        $indexed = $this->indexedOf($did, $keys);
        $before = $this->aggregatorsOf($did, $indexed);

        foreach (array_chunk($changed, FeedRepository::ROWS_PER_STATEMENT) as $chunk) {
            $values = [];
            foreach ($chunk as $subscription) {
                array_push(
                    $values,
                    $subscription->key(),
                    $subscription->chosenTitle(),
                    $subscription->copies->place()->value,
                );
            }

            // The WHERE ends the SELECT: without it, SQLite would read ON CONFLICT as the constraint of a join.
            $this->connection->executeStatement(
                'WITH changed (record_key, title, place) AS (VALUES '
                . implode(', ', array_fill(0, \count($chunk), value: '(?, ?, ?)'))
                . <<<'SQL'
                    )
                    INSERT INTO account_feed (account_id, feed_id, title, place)
                    SELECT account.account_id, feed.feed_id, changed.title, changed.place
                    FROM changed JOIN feed ON feed.record_key = changed.record_key, account
                    WHERE account.did = ?
                    ON CONFLICT (account_id, feed_id) DO UPDATE SET title = excluded.title, place = excluded.place
                    SQL,
                [...$values, $did->value],
            );
        }

        $this->categories->write($did, $changed);
        $this->moves->forgetFrom($did, $keys);
        $private = array_keys(array_filter($changed, static fn(Subscription $subscription): bool => $subscription
            ->copies
            ->place()
            ->isPrivate()));
        if ([] !== $private) {
            $this->feeds->markPrivate(array_map(strval(...), $private));
        }

        $after = $this->aggregatorsOf($did, $indexed);
        $this->copies->refreshFeeds($did, array_values(array_diff($keys, $indexed)));
        $this->copies->recategorize(
            $did,
            array_values(array_diff($after, $before)),
            array_values(array_diff($before, $after)),
        );
    }

    /**
     * @param list<string> $keys
     *
     * @return list<string> those of these feeds that the index of the account holds
     */
    private function indexedOf(Did $did, array $keys): array
    {
        /** @var list<string> */
        return [] === $keys ? [] : $this->connection->fetchFirstColumn(<<<'SQL'
                SELECT feed.record_key FROM account
                JOIN account_feed ON account_feed.account_id = account.account_id
                JOIN feed ON feed.feed_id = account_feed.feed_id
                WHERE account.did = :did AND feed.record_key IN (:keys)
                SQL, ['did' => $did->value, 'keys' => $keys], ['keys' => ArrayParameterType::STRING]);
    }

    /**
     * @param list<string> $keys
     *
     * @return list<string> those of these feeds that the account puts in the category "aggregator"
     */
    private function aggregatorsOf(Did $did, array $keys): array
    {
        $aggregator = ArticleCopy::inAggregator('account.account_id', 'feed.feed_id');

        /** @var list<string> */
        return [] === $keys ? [] : $this->connection->fetchFirstColumn(<<<SQL
                SELECT feed.record_key FROM account, feed
                WHERE account.did = :did AND feed.record_key IN (:keys) AND {$aggregator}
                SQL, ['did' => $did->value, 'keys' => $keys], ['keys' => ArrayParameterType::STRING]);
    }

    /**
     * The keys of the feeds that the index of the account holds: those of its library too, which a session without
     * the access to the library does not read.
     *
     * @return list<string>
     */
    public function keysOf(Did $did): array
    {
        /** @var list<string> */
        return $this->connection->fetchFirstColumn(
            <<<'SQL'
                SELECT feed.record_key FROM account
                JOIN account_feed ON account_feed.account_id = account.account_id
                JOIN feed ON feed.feed_id = account_feed.feed_id
                WHERE account.did = :did
                SQL,
            ['did' => $did->value],
        );
    }

    /**
     * The subscriptions that an import wrote enter the index of the account without unread articles: the articles that
     * the first reading of their feeds found are older than the subscription. A feed that did not answer at its opening
     * skips the articles of its first reading that succeeds. A visit that reads them afterwards finds them indexed, and
     * adds nothing either.
     *
     * @param list<Subscription> $subscriptions
     */
    public function addImported(Did $did, array $subscriptions, \DateTimeImmutable $now): void
    {
        $changed = [];
        foreach ($subscriptions as $subscription) {
            $changed[$subscription->key()] = $subscription;
        }

        $this->feeds->addMissing(
            array_values(array_map(static fn(Subscription $subscription) => $subscription->feed, $changed)),
            $now,
        );
        $this->connection->transactional(function () use ($did, $changed): void {
            $this->write($did, $changed);
            // A feed that no reading reached yet: its first reading records articles older than the subscription.
            $this->connection->executeStatement(<<<'SQL'
                UPDATE account_feed SET skips_backlog = 1
                WHERE account_id = (SELECT account_id FROM account WHERE did = :did)
                AND feed_id IN (SELECT feed_id FROM feed WHERE record_key IN (:keys) AND last_succeeded_at IS NULL)
                SQL, ['did' => $did->value, 'keys' => array_keys($changed)], ['keys' => ArrayParameterType::STRING]);
        });
    }

    /**
     * The account follows the feed of $moved instead of the one of $old, whose address changed on the screen "Edit":
     * the new feed enters the index without unread articles, as an imported one does, since the articles of the old
     * address stay under it (MovedFeedRepository), and the old feed leaves the index.
     */
    public function moved(Did $did, Subscription $old, Subscription $moved, \DateTimeImmutable $now): void
    {
        $this->connection->transactional(function () use ($did, $old, $moved, $now): void {
            $this->addImported($did, [$moved], $now);
            // A feed that its readers left for a while brings, at its next reading, articles older than the move.
            $this->connection->executeStatement(<<<'SQL'
                UPDATE account_feed SET skips_backlog = 1
                WHERE account_id = (SELECT account_id FROM account WHERE did = :did)
                AND feed_id = (SELECT feed_id FROM feed WHERE record_key = :key AND last_succeeded_at < :stale)
                SQL, [
                'did' => $did->value,
                'key' => $moved->key(),
                'stale' => $now->modify(\sprintf('-%d seconds', 2 * Feed::INTERVAL)),
            ], ['stale' => Types::DATETIME_IMMUTABLE]);
            $this->moves->record($did, $old->key(), $moved->key(), $now);
            $this->remove($did, [$old->key()]);
        });
    }

    /**
     * The account follows the feed of $kept alone, which it followed already, instead of the one of $old too: the
     * articles of the old feed stay under the kept one (MovedFeedRepository). The kept feed is no new subscription: its
     * articles keep their state, and its next reading brings its new articles as before.
     */
    public function merged(Did $did, Subscription $old, Subscription $kept, \DateTimeImmutable $now): void
    {
        $this->connection->transactional(function () use ($did, $old, $kept, $now): void {
            $this->write($did, [$kept->key() => $kept]);
            $this->moves->record($did, $old->key(), $kept->key(), $now);
            $this->remove($did, [$old->key()]);
        });
    }

    /**
     * The feeds that the account left leave its index, with their categories. The rows of the read state show their
     * other copies, or keep their state out of the lists.
     *
     * @param list<string> $keys
     */
    public function remove(Did $did, array $keys): void
    {
        $this->categories->remove($did, $keys);
        $this->connection->executeStatement(<<<'SQL'
            DELETE FROM account_feed
            WHERE account_id = (SELECT account_id FROM account WHERE did = :did)
            AND feed_id IN (SELECT feed_id FROM feed WHERE record_key IN (:keys))
            SQL, ['did' => $did->value, 'keys' => $keys], ['keys' => ArrayParameterType::STRING]);
        $this->copies->refreshFeeds($did, $keys);
    }

    /**
     * @see MovedFeedRepository::purge()
     */
    public function purgeMoves(\DateTimeImmutable $readerSince): void
    {
        $this->moves->purge($readerSince);
    }
}
