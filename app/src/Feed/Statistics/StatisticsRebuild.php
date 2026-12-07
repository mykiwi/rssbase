<?php

declare(strict_types=1);

namespace App\Feed\Statistics;

use Doctrine\DBAL\Connection;

/**
 * Computes the counters of the statistics of feeds again from their articles: feed_day and feed_section. The migration
 * that creates them fills them for the articles kept before, without the services of the application. The tests check
 * that ArticleRepository::record keeps the numbers equal to what this class computes. The date of the oldest article
 * of a site or a section may stay older: a new address of an article never moves it forward.
 */
final class StatisticsRebuild
{
    /**
     * @param ?int $feedId null for all the feeds
     */
    public static function run(Connection $connection, ?int $feedId = null): void
    {
        $filter = null === $feedId ? '' : 'WHERE feed_id = :feed';
        $parameters = null === $feedId ? [] : ['feed' => $feedId];

        $connection->executeStatement("DELETE FROM feed_day {$filter}", $parameters);
        $connection->executeStatement("DELETE FROM feed_section {$filter}", $parameters);

        $connection->executeStatement(<<<SQL
            INSERT INTO feed_day (feed_id, day, article_count)
            SELECT feed_id, date(published_at), count(*) FROM article {$filter}
            GROUP BY feed_id, date(published_at)
            SQL, $parameters);

        // One feed at a time in memory: a large database holds hundreds of thousands of articles.
        $feed = null;
        $counts = new SectionCounts();
        $articles = $connection->iterateAssociative(
            "SELECT feed_id, url, published_at FROM article {$filter} ORDER BY feed_id",
            $parameters,
        );
        foreach ($articles as $article) {
            /** @var array{feed_id: int, url: ?string, published_at: string} $article */
            if ($article['feed_id'] !== $feed) {
                self::insertSections($connection, $feed, $counts);
                $feed = $article['feed_id'];
                $counts = new SectionCounts();
            }

            $counts->add($article['url'], $article['published_at']);
        }

        self::insertSections($connection, $feed, $counts);
    }

    private static function insertSections(Connection $connection, ?int $feedId, SectionCounts $counts): void
    {
        if (null === $feedId) {
            return;
        }

        foreach ($counts->rows() as $row) {
            $connection->insert('feed_section', [
                'feed_id' => $feedId,
                'site' => $row['site'],
                'path' => $row['path'],
                'article_count' => $row['count'],
                'first_published_at' => $row['first'],
            ]);
        }
    }
}
