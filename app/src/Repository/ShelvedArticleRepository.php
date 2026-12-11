<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\ArticleLine;
use App\Article\ArticlePage;
use App\Article\ListCursor;
use App\Article\Shelf;
use App\AtProto\Identity\Did;
use App\Entity\ShelvedArticle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<ShelvedArticle>
 */
final class ShelvedArticleRepository extends ServiceEntityRepository
{
    use ReadsArticleLines;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ShelvedArticle::class);
    }

    /**
     * A page of the articles that the account keeps on a shelf (ReadsArticleLines). The rows of a feed that the
     * account left stay, out of the list.
     *
     * @return list<ArticleLine>
     */
    public function findLines(
        Did $did,
        Shelf $shelf,
        ?ListCursor $before,
        ?ListCursor $after,
        int $limit = ArticlePage::SIZE + 1,
    ): array {
        $state = self::STATE;
        $shelves = self::SHELVES;
        $target = self::target();
        $followed = self::followedFeed('shelved_article.feed_id');

        return $this->pageOf('shelved_article', static fn(string $place, string $order): string => <<<SQL
            SELECT article.article_id, article.title, article.url, {$target}, article.published_at,
                article.reading_minutes, feed.record_key,
                COALESCE(account_feed.title, feed.title, feed.url) AS feed_title, feed.icon_url,
                COALESCE(feed.site_url, feed.url) AS feed_site,
                {$state}, {$shelves}
            FROM account
            JOIN shelved_article ON shelved_article.account_id = account.account_id
            JOIN account_feed ON account_feed.account_id = account.account_id AND account_feed.feed_id = {$followed}
            JOIN article ON article.article_id = shelved_article.article_id
            JOIN feed ON feed.feed_id = account_feed.feed_id
            WHERE account.did = :did AND shelved_article.shelf = :shelf {$place}
            {$order} LIMIT {$limit}
            SQL, ['did' => $did->value, 'shelf' => $shelf->value], $before, $after);
    }

    /**
     * The articles among these that a feed of the account publishes go on the shelf. An article already there stays
     * as it was.
     *
     * @param list<Uuid> $ids
     */
    public function add(Did $did, array $ids, Shelf $shelf, \DateTimeImmutable $now): void
    {
        if ([] === $ids) {
            return;
        }

        $followed = self::followedFeed('article.feed_id');
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<SQL
                INSERT INTO shelved_article (account_id, article_id, shelf, feed_id, published_at, shelved_at)
                SELECT account.account_id, article.article_id, :shelf, article.feed_id, article.published_at, :now
                FROM account
                JOIN article ON article.article_id IN (:ids)
                JOIN account_feed ON account_feed.account_id = account.account_id AND account_feed.feed_id = {$followed}
                WHERE account.did = :did
                ON CONFLICT (account_id, shelf, article_id) DO NOTHING
                SQL, [
                'did' => $did->value,
                'ids' => self::binary($ids),
                'shelf' => $shelf->value,
                'now' => $now,
            ], ['ids' => ArrayParameterType::BINARY, 'now' => Types::DATETIME_IMMUTABLE]);
    }

    /**
     * @param list<Uuid> $ids
     *
     * @return list<Uuid> the articles that left the shelf
     */
    public function remove(Did $did, array $ids, Shelf $shelf): array
    {
        if ([] === $ids) {
            return [];
        }

        $removed = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchFirstColumn(<<<'SQL'
                DELETE FROM shelved_article
                WHERE account_id = (SELECT account_id FROM account WHERE did = :did) AND shelf = :shelf
                    AND article_id IN (:ids)
                RETURNING article_id
                SQL, [
                'did' => $did->value,
                'ids' => self::binary($ids),
                'shelf' => $shelf->value,
            ], ['ids' => ArrayParameterType::BINARY]);

        return array_map(static fn(mixed $id): Uuid => Uuid::fromBinary(\is_string($id) ? $id : ''), $removed);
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
