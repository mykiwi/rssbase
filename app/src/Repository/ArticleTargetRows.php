<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Uid\Uuid;

/**
 * The targets of the articles of a feed (App\Article\ArticleTarget), as their catch-up reads and writes them all
 * (App\Feed\Refresh\ArticleTargets). A reading writes those of its own articles with them (ArticleRepository::record).
 */
final readonly class ArticleTargetRows
{
    public function __construct(
        private Connection $connection,
        private ArticleCopies $copies,
    ) {}

    /**
     * @return iterable<array{id: string, url: ?string, target: ?string, targetKey: ?string, leavesSite: bool, addressKey: ?string}>
     *         each article of the feed, its id in 16 bytes
     */
    public function articlesOf(int $feedId): iterable
    {
        $rows = $this->connection->iterateAssociative(
            <<<'SQL'
                SELECT article_id, url, target_url, target_key, leaves_site, address_key FROM article
                WHERE feed_id = :feed
                SQL,
            ['feed' => $feedId],
        );
        foreach ($rows as $row) {
            /** @var array{article_id: string, url: ?string, target_url: ?string, target_key: ?string, leaves_site: int, address_key: ?string} $row */
            yield [
                'id' => $row['article_id'],
                'url' => $row['url'],
                'target' => $row['target_url'],
                'targetKey' => $row['target_key'],
                'leavesSite' => 1 === $row['leaves_site'],
                'addressKey' => $row['address_key'],
            ];
        }
    }

    /**
     * Writes the targets, their keys and the flags of these articles, with their copies, in one transaction. An
     * article whose page changes loses the feeds that the old page announced, and waits for the search of the new one.
     *
     * @param list<array{id: string, url: ?string, target: ?string, targetKey: ?string, leavesSite: bool, addressKey: ?string}> $rows
     *        the articles as articlesOf() gave them, with their new target, its key and their flag
     * @param list<array{Uuid, string, ?string}> $copies the articles whose key or site changed, with their keys before
     *                                                  (ArticleCopies::rekeyEntries())
     */
    public function write(array $rows, array $copies): void
    {
        $this->connection->transactional(function () use ($rows, $copies): void {
            foreach ($rows as $row) {
                $this->connection->executeStatement(<<<'SQL'
                    UPDATE article SET target_url = :target, target_key = :target_key, leaves_site = :leaves_site,
                        announced_feeds = CASE
                            WHEN COALESCE(:target, url) IS COALESCE(target_url, url) THEN announced_feeds
                        END
                    WHERE article_id = :id
                    SQL, [
                    'target' => $row['target'],
                    'target_key' => $row['targetKey'],
                    'leaves_site' => $row['leavesSite'],
                    'id' => $row['id'],
                ], [
                    'target_key' => ParameterType::BINARY,
                    'leaves_site' => ParameterType::BOOLEAN,
                    'id' => ParameterType::BINARY,
                ]);
            }

            $this->copies->rekeyEntries($copies);
        });
    }
}
