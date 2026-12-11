<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\FeedDay;
use App\Feed\Refresh\EntryRow;
use App\Feed\Statistics\SectionCounts;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * The counters of the statistics of the feeds, feed_day and feed_section, kept in the transaction of
 * ArticleRepository::record: the date of an article never changes, so only a new article or a new address of an
 * article moves them. The page of a feed reads them by their unique keys, for all the readers of the feed.
 *
 * @extends ServiceEntityRepository<FeedDay>
 */
final class FeedStatisticsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FeedDay::class);
    }

    /**
     * @param list<Uuid> $ids new articles of the feed, already written
     */
    public function addArrivals(int $feedId, array $ids): void
    {
        if ([] === $ids) {
            return;
        }

        $connection = $this->getEntityManager()->getConnection();
        $parameters = ['feed' => $feedId, 'ids' => self::binary($ids)];
        $types = ['ids' => ArrayParameterType::BINARY];
        $connection->executeStatement(<<<'SQL'
            INSERT INTO feed_day (feed_id, day, article_count)
            SELECT feed_id, date(published_at), count(*) FROM article
            WHERE feed_id = :feed AND article_id IN (:ids)
            GROUP BY feed_id, date(published_at)
            ON CONFLICT (feed_id, day) DO UPDATE SET article_count = feed_day.article_count + excluded.article_count
            SQL, $parameters, $types);

        $counts = new SectionCounts();
        $articles = $connection->iterateAssociative(
            'SELECT url, published_at FROM article WHERE feed_id = :feed AND article_id IN (:ids)',
            $parameters,
            $types,
        );
        foreach ($articles as $article) {
            /** @var array{url: ?string, published_at: string} $article */
            $counts->add($article['url'], $article['published_at']);
        }

        self::addSections($connection, $feedId, $counts);
    }

    /**
     * Moves the known articles whose address changes from the sections of their former address to those of the new
     * one.
     *
     * @param list<EntryRow>                                                $rows  already written
     * @param array<string, array{id: Uuid, url: ?string, bodyHash: ?string, target: ?string}> $known the rows as they were, by identity
     */
    public function moveAddresses(int $feedId, array $rows, array $known): void
    {
        $formerAddresses = [];
        foreach ($rows as $row) {
            $former = $known[$row->entry->identity] ?? null;
            if (null !== $former && $former['url'] !== $row->entry->url) {
                $formerAddresses[$row->id->toBinary()] = $former['url'];
            }
        }

        if ([] === $formerAddresses) {
            return;
        }

        $connection = $this->getEntityManager()->getConnection();
        $added = new SectionCounts();
        $removed = new SectionCounts();
        $articles = $connection->iterateAssociative(
            'SELECT article_id, url, published_at FROM article WHERE feed_id = :feed AND article_id IN (:ids)',
            ['feed' => $feedId, 'ids' => array_keys($formerAddresses)],
            ['ids' => ArrayParameterType::BINARY],
        );
        foreach ($articles as $article) {
            /** @var array{article_id: string, url: ?string, published_at: string} $article */
            $added->add($article['url'], $article['published_at']);
            $removed->add($formerAddresses[$article['article_id']] ?? null, $article['published_at']);
        }

        // The additions first: a row that the move keeps never falls to zero on the way.
        self::addSections($connection, $feedId, $added);
        foreach ($removed->rows() as $row) {
            $connection->executeStatement(
                <<<'SQL'
                    UPDATE feed_section SET article_count = article_count - :count
                    WHERE feed_id = :feed AND site = :site AND path = :path
                    SQL,
                ['count' => $row['count'], 'feed' => $feedId, 'site' => $row['site'], 'path' => $row['path']],
            );
        }

        $connection->executeStatement('DELETE FROM feed_section WHERE feed_id = :feed AND article_count <= 0', [
            'feed' => $feedId,
        ]);
    }

    /**
     * @return array<string, int> the articles of each day of the feed that has some, by day "2026-12-07", in order
     */
    public function days(string $feedKey): array
    {
        /** @var array<string, int> */
        return $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllKeyValue(
                <<<'SQL'
                    SELECT feed_day.day, feed_day.article_count FROM feed
                    JOIN feed_day ON feed_day.feed_id = feed.feed_id
                    WHERE feed.record_key = :key
                    ORDER BY feed_day.day
                    SQL,
                ['key' => $feedKey],
            );
    }

    /**
     * The new articles of all the feeds, by day, for the home of the administration.
     *
     * @return array<string, int> the articles of each day from this one that has some, by day "2026-12-07"
     */
    public function articlesByDaySince(\DateTimeImmutable $from): array
    {
        /** @var array<string, int> */
        return $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllKeyValue('SELECT day, SUM(article_count) FROM feed_day WHERE day >= :from GROUP BY day', [
                'from' => $from->format('Y-m-d'),
            ]);
    }

    /**
     * @return list<array{site: string, path: string, count: int, first: string}> every site and section of the feed
     */
    public function sections(string $feedKey): array
    {
        /** @var list<array{site: string, path: string, count: int, first: string}> */
        return $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<'SQL'
                    SELECT feed_section.site, feed_section.path, feed_section.article_count AS count,
                        feed_section.first_published_at AS first
                    FROM feed
                    JOIN feed_section ON feed_section.feed_id = feed.feed_id
                    WHERE feed.record_key = :key
                    SQL,
                ['key' => $feedKey],
            );
    }

    private static function addSections(Connection $connection, int $feedId, SectionCounts $counts): void
    {
        foreach ($counts->rows() as $row) {
            $connection->executeStatement(
                <<<'SQL'
                    INSERT INTO feed_section (feed_id, site, path, article_count, first_published_at)
                    VALUES (:feed, :site, :path, :count, :first)
                    ON CONFLICT (feed_id, site, path) DO UPDATE SET
                        article_count = feed_section.article_count + excluded.article_count,
                        first_published_at = min(feed_section.first_published_at, excluded.first_published_at)
                    SQL,
                [
                    'feed' => $feedId,
                    'site' => $row['site'],
                    'path' => $row['path'],
                    'count' => $row['count'],
                    'first' => $row['first'],
                ],
            );
        }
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
