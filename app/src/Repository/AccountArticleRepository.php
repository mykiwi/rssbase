<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\Shelf;
use App\AtProto\Identity\Did;
use App\Entity\AccountArticle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * What the reader does with an article, on all its copies at once (ArticleCopy): the action reaches the row of the
 * key of the article for the account. Only the articles of the feeds that the account follows have a key: another
 * article changes nothing.
 *
 * @extends ServiceEntityRepository<AccountArticle>
 */
final class AccountArticleRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly ArticleCopies $copies,
    ) {
        parent::__construct($registry, AccountArticle::class);
    }

    /**
     * The unread articles among these become read at this date.
     *
     * @param list<Uuid> $ids
     *
     * @return list<Uuid> the articles that became read
     */
    public function markRead(Did $did, array $ids, \DateTimeImmutable $readAt): array
    {
        return $this->change(
            $did,
            $ids,
            'unread = 0, read_at = :read_at',
            'unread = 1',
            ['read_at' => $readAt],
            ['read_at' => Types::DATETIME_IMMUTABLE],
        );
    }

    /**
     * The read articles among these become unread again.
     *
     * @param list<Uuid> $ids
     *
     * @return list<Uuid> the articles that became unread
     */
    public function markUnread(Did $did, array $ids): array
    {
        return $this->change($did, $ids, 'unread = 1, read_at = NULL', 'read_at IS NOT NULL');
    }

    /**
     * The article becomes read at this date, whether it was unread or came before the subscription. An article read
     * before keeps its date. An article from before the subscription gets a row marked as such (add()).
     */
    public function open(Did $did, Uuid $id, \DateTimeImmutable $readAt): void
    {
        $this->add(
            $did,
            [$id],
            'read_at',
            $readAt,
            'unread = 0, read_at = COALESCE(account_article.read_at, excluded.read_at)',
        );
    }

    /**
     * The articles among these go on the shelf. An article already there stays as it was.
     *
     * @param list<Uuid> $ids
     */
    public function shelve(Did $did, array $ids, Shelf $shelf, \DateTimeImmutable $now): void
    {
        $column = self::column($shelf);
        $this->add($did, $ids, $column, $now, "{$column} = COALESCE(account_article.{$column}, excluded.{$column})");
    }

    /**
     * @param list<Uuid> $ids
     *
     * @return list<Uuid> the articles that left the shelf
     */
    public function unshelve(Did $did, array $ids, Shelf $shelf): array
    {
        $column = self::column($shelf);

        return $this->change($did, $ids, "{$column} = NULL", "{$column} IS NOT NULL");
    }

    /**
     * Changes the rows of the keys of these articles that match the condition, then deletes those left without state.
     *
     * @param list<Uuid>                                   $ids
     * @param array<string, mixed>                         $parameters
     * @param array<string, ParameterType|string>    $types
     *
     * @return list<Uuid> the articles whose row changed
     */
    // The parts of the statement, then their parameters.
    // @mago-expect lint:excessive-parameter-list
    private function change(
        Did $did,
        array $ids,
        string $set,
        string $condition,
        array $parameters = [],
        array $types = [],
    ): array {
        $keys = $this->keysOf($did, $ids);
        if ([] === $keys) {
            return [];
        }

        $connection = $this->getEntityManager()->getConnection();
        $changed = $connection->transactional(static function () use (
            $connection,
            $did,
            $keys,
            $set,
            $condition,
            $parameters,
            $types,
        ): array {
            $account = '(SELECT account_id FROM account WHERE did = :did)';
            $changed = $connection->fetchFirstColumn(<<<SQL
                UPDATE account_article SET {$set}
                WHERE account_id = {$account} AND address_key IN (:keys) AND {$condition}
                RETURNING address_key
                SQL, [
                'did' => $did->value,
                'keys' => array_values(array_unique($keys)),
                ...$parameters,
            ], ['keys' => ArrayParameterType::BINARY, ...$types]);
            $connection->executeStatement(<<<SQL
                DELETE FROM account_article
                WHERE account_id = {$account} AND address_key IN (:keys) AND unread = 0 AND read_at IS NULL
                    AND favorite_at IS NULL AND later_at IS NULL
                SQL, ['did' => $did->value, 'keys' => $changed], ['keys' => ArrayParameterType::BINARY]);

            return $changed;
        });

        return array_values(array_map(
            Uuid::fromString(...),
            array_keys(array_filter($keys, static fn(string $key): bool => \in_array($key, $changed, strict: true))),
        ));
    }

    /**
     * Gives these articles a row with the date in the column, or sets it on the row of their key, then shows the copy
     * that the row of a new key takes. A new row is one of an article older than the subscription, as an article that
     * arrives after it has a row already (ArticleCopies).
     *
     * @param list<Uuid> $ids
     */
    private function add(Did $did, array $ids, string $column, \DateTimeImmutable $at, string $update): void
    {
        if ([] === $ids) {
            return;
        }

        $key = ArticleCopy::key('article', 'account.account_id', 'account_feed.feed_id');
        $followed = ArticleCopy::followedFeed('account.account_id', 'article.feed_id');
        $connection = $this->getEntityManager()->getConnection();
        $connection->transactional(function () use (
            $connection,
            $did,
            $ids,
            $column,
            $at,
            $update,
            $key,
            $followed,
        ): void {
            $this->copies->show($connection->fetchFirstColumn(<<<SQL
                INSERT INTO account_article (account_id, address_key, article_id, feed_id, published_at, arrival,
                    before_subscription, {$column})
                SELECT account.account_id, {$key}, article.article_id, article.feed_id, article.published_at,
                    article.rowid, 1, :at
                FROM account
                JOIN article ON article.article_id IN (:ids)
                JOIN account_feed ON account_feed.account_id = account.account_id
                    AND account_feed.feed_id = {$followed}
                WHERE account.did = :did
                ON CONFLICT (account_id, address_key) DO UPDATE SET {$update}
                RETURNING account_article_id
                SQL, [
                'did' => $did->value,
                'ids' => array_map(static fn(Uuid $id): string => $id->toBinary(), $ids),
                'at' => $at,
            ], ['ids' => ArrayParameterType::BINARY, 'at' => Types::DATETIME_IMMUTABLE]));
        });
    }

    /**
     * @param list<Uuid> $ids
     *
     * @return array<string, string> the key of each of these articles for the account, by its id in RFC 4122 form
     */
    private function keysOf(Did $did, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $key = ArticleCopy::key('article', 'account.account_id', 'account_feed.feed_id');
        $followed = ArticleCopy::followedFeed('account.account_id', 'article.feed_id');
        /** @var list<array{string, string}> $rows */
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllNumeric(<<<SQL
                SELECT article.article_id, {$key} FROM account
                JOIN article ON article.article_id IN (:ids)
                JOIN account_feed ON account_feed.account_id = account.account_id AND account_feed.feed_id = {$followed}
                WHERE account.did = :did
                SQL, [
                'did' => $did->value,
                'ids' => array_map(static fn(Uuid $id): string => $id->toBinary(), $ids),
            ], ['ids' => ArrayParameterType::BINARY]);

        $keys = [];
        foreach ($rows as [$id, $key]) {
            $keys[Uuid::fromBinary($id)->toRfc4122()] = $key;
        }

        return $keys;
    }

    private static function column(Shelf $shelf): string
    {
        return match ($shelf) {
            Shelf::Favorites => 'favorite_at',
            Shelf::Later => 'later_at',
        };
    }
}
