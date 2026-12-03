<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Entity\ReadArticle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<ReadArticle>
 */
final class ReadArticleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReadArticle::class);
    }

    /**
     * The unread articles of the account among these become read at this date.
     *
     * @param list<Uuid> $ids
     *
     * @return list<Uuid> the articles that became read
     */
    public function addUnread(Did $did, array $ids, \DateTimeImmutable $readAt): array
    {
        if ([] === $ids) {
            return [];
        }

        $moved = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchFirstColumn(<<<'SQL'
                INSERT INTO read_article (account_id, article_id, feed_id, published_at, read_at)
                SELECT unread_article.account_id, unread_article.article_id, unread_article.feed_id,
                    unread_article.published_at, :read_at
                FROM account JOIN unread_article ON unread_article.account_id = account.account_id
                WHERE account.did = :did AND unread_article.article_id IN (:ids)
                ON CONFLICT (account_id, article_id) DO NOTHING
                RETURNING article_id
                SQL, [
                'did' => $did->value,
                'ids' => self::binary($ids),
                'read_at' => $readAt,
            ], ['ids' => ArrayParameterType::BINARY, 'read_at' => Types::DATETIME_IMMUTABLE]);

        return array_map(static fn(mixed $id): Uuid => Uuid::fromBinary(\is_string($id) ? $id : ''), $moved);
    }

    /**
     * The article becomes read at this date when it belongs to a feed that the account follows, whether it was unread
     * or came before the subscription. An article already read keeps its date.
     */
    public function addOpened(Did $did, Uuid $id, \DateTimeImmutable $readAt): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                INSERT INTO read_article (account_id, article_id, feed_id, published_at, read_at)
                SELECT account.account_id, article.article_id, article.feed_id, article.published_at, :read_at
                FROM account
                JOIN account_feed ON account_feed.account_id = account.account_id
                JOIN article ON article.feed_id = account_feed.feed_id
                WHERE account.did = :did AND article.article_id = :id
                ON CONFLICT (account_id, article_id) DO NOTHING
                SQL, [
                'did' => $did->value,
                'id' => $id->toBinary(),
                'read_at' => $readAt,
            ], ['id' => ParameterType::BINARY, 'read_at' => Types::DATETIME_IMMUTABLE]);
    }

    /**
     * @param list<Uuid> $ids
     */
    public function remove(Did $did, array $ids): void
    {
        if ([] === $ids) {
            return;
        }

        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                DELETE FROM read_article
                WHERE account_id = (SELECT account_id FROM account WHERE did = :did) AND article_id IN (:ids)
                SQL, ['did' => $did->value, 'ids' => self::binary($ids)], ['ids' => ArrayParameterType::BINARY]);
    }

    /**
     * @param list<Uuid> $ids
     *
     * @return list<string>
     */
    private static function binary(array $ids): array
    {
        return array_map(static fn(Uuid $id): string => $id->toBinary(), $ids);
    }
}
