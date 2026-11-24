<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Article;
use App\Feed\Refresh\EntryRow;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Article>
 */
final class ArticleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Article::class);
    }

    /**
     * The articles of a feed that a reading finds again, with the digest of the content written for each.
     *
     * @param list<string> $identities
     *
     * @return array<string, array{id: Uuid, bodyHash: ?string}> by identity
     */
    public function findKnown(int $feedId, array $identities): array
    {
        if ([] === $identities) {
            return [];
        }

        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                'SELECT identity, article_id, body_hash FROM article WHERE feed_id = :feed AND identity IN (:identities)',
                ['feed' => $feedId, 'identities' => $identities],
                ['identities' => ArrayParameterType::BINARY],
            );

        $known = [];
        foreach ($rows as $row) {
            /** @var array{identity: string, article_id: string, body_hash: ?string} $row */
            $known[$row['identity']] = ['id' => Uuid::fromBinary($row['article_id']), 'bodyHash' => $row['body_hash']];
        }

        return $known;
    }

    /**
     * Inserts the new articles and updates the others, in one transaction. The date of an article never changes, and
     * a row that did not change is not written.
     *
     * @param list<EntryRow> $rows
     */
    public function record(int $feedId, array $rows): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $connection->transactional(static function () use ($connection, $feedId, $rows): void {
            foreach ($rows as $row) {
                $connection->executeStatement(<<<'SQL'
                    INSERT INTO article (
                        article_id, feed_id, identity, url, title, author, published_at, first_seen_at,
                        reading_minutes, body_hash
                    )
                    VALUES (
                        :id, :feed, :identity, :url, :title, :author, COALESCE(:published, CURRENT_TIMESTAMP),
                        CURRENT_TIMESTAMP, :minutes, :hash
                    )
                    ON CONFLICT (feed_id, identity) DO UPDATE SET
                        url = excluded.url,
                        title = excluded.title,
                        author = excluded.author,
                        reading_minutes = CASE
                            WHEN article.full_state = 'fetched' THEN article.reading_minutes
                            ELSE excluded.reading_minutes
                        END,
                        body_hash = excluded.body_hash
                    WHERE article.url IS NOT excluded.url
                        OR article.title IS NOT excluded.title
                        OR article.author IS NOT excluded.author
                        OR article.body_hash IS NOT excluded.body_hash
                    SQL, [
                    'id' => $row->id->toBinary(),
                    'feed' => $feedId,
                    'identity' => $row->entry->identity,
                    'url' => $row->entry->url,
                    'title' => $row->title,
                    'author' => $row->entry->author,
                    'published' => $row->publishedAt,
                    'minutes' => $row->readingMinutes,
                    'hash' => $row->bodyHash,
                ], [
                    'id' => ParameterType::BINARY,
                    'identity' => ParameterType::BINARY,
                    'published' => Types::DATETIME_IMMUTABLE,
                    'hash' => ParameterType::BINARY,
                ]);
            }
        });
    }
}
