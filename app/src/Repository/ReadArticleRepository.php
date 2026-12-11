<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\ArticlePage;
use App\Article\HistoryCursor;
use App\Article\ReadLine;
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
    use ReadsArticleLines;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReadArticle::class);
    }

    /**
     * A page of the history of the account: the articles of the feeds that it follows, the last read first. Without
     * $after, read before $before; with it, the first read first, read after $after. One more line than a page tells
     * whether another page follows. A limit of one gives the article next to the cursor.
     *
     * @return list<ReadLine>
     */
    public function findLines(
        Did $did,
        ?HistoryCursor $before,
        ?HistoryCursor $after,
        int $limit = ArticlePage::SIZE + 1,
    ): array {
        $newer = null !== $after;
        $cursor = $after ?? $before;
        $direction = $newer ? 'ASC' : 'DESC';
        $place = null === $cursor
            ? ''
            : \sprintf(
                'AND (read_article.read_at, read_article.published_at, read_article.article_id) %s (:read_at, :at, :id)',
                $newer ? '>' : '<',
            );

        $shelves = self::SHELVES;
        $target = self::target();
        $followed = self::followedFeed('read_article.feed_id');
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<SQL
                    SELECT article.article_id, article.title, article.url, {$target}, article.published_at,
                        article.reading_minutes, feed.record_key,
                        COALESCE(account_feed.title, feed.title, feed.url) AS feed_title, feed.icon_url,
                        COALESCE(feed.site_url, feed.url) AS feed_site,
                        'read' AS state, {$shelves}, read_article.read_at
                    FROM account
                    JOIN read_article ON read_article.account_id = account.account_id
                    JOIN account_feed ON account_feed.account_id = account.account_id
                        AND account_feed.feed_id = {$followed}
                    JOIN article ON article.article_id = read_article.article_id
                    JOIN feed ON feed.feed_id = account_feed.feed_id
                    WHERE account.did = :did {$place}
                    ORDER BY read_article.read_at {$direction}, read_article.published_at {$direction},
                        read_article.article_id {$direction}
                    LIMIT {$limit}
                    SQL,
                null === $cursor
                    ? ['did' => $did->value]
                    : [
                        'did' => $did->value,
                        'read_at' => $cursor->readAt,
                        'at' => $cursor->publishedAt,
                        'id' => $cursor->id->toBinary(),
                    ],
                [
                    'read_at' => Types::DATETIME_IMMUTABLE,
                    'at' => Types::DATETIME_IMMUTABLE,
                    'id' => ParameterType::BINARY,
                ],
            );

        return array_map(
            static function (array $row): ReadLine {
                $line = self::line($row);
                /** @var array{read_at: string} $row */
                $readAt = new \DateTimeImmutable($row['read_at'], new \DateTimeZone('UTC'));

                return new ReadLine($line, new HistoryCursor($readAt, $line->place->publishedAt, $line->place->id));
            },
            $rows,
        );
    }

    /**
     * The place of the article in the history of the account, null when the account has not read it.
     */
    public function findPlace(Did $did, Uuid $id): ?HistoryCursor
    {
        $row = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAssociative(<<<'SQL'
                SELECT read_article.read_at, read_article.published_at FROM read_article
                JOIN account ON account.account_id = read_article.account_id
                WHERE account.did = :did AND read_article.article_id = :id
                SQL, ['did' => $did->value, 'id' => $id->toBinary()], ['id' => ParameterType::BINARY]);

        /** @var array{read_at: string, published_at: string}|false $row */
        return false === $row
            ? null
            : new HistoryCursor(
                new \DateTimeImmutable($row['read_at'], new \DateTimeZone('UTC')),
                new \DateTimeImmutable($row['published_at'], new \DateTimeZone('UTC')),
                $id,
            );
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
        $followed = self::followedFeed('article.feed_id');
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<SQL
                INSERT INTO read_article (account_id, article_id, feed_id, published_at, read_at)
                SELECT account.account_id, article.article_id, article.feed_id, article.published_at, :read_at
                FROM account
                JOIN article ON article.article_id = :id
                JOIN account_feed ON account_feed.account_id = account.account_id AND account_feed.feed_id = {$followed}
                WHERE account.did = :did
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
