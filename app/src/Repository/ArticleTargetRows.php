<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * The targets of the articles of a feed (App\Article\ArticleTarget), as their catch-up reads and writes them all
 * (App\Feed\Refresh\ArticleTargets). A reading writes those of its own articles with them (ArticleRepository::record).
 */
final readonly class ArticleTargetRows
{
    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @return iterable<array{string, ?string}> the id in 16 bytes and the address of each article of the feed
     */
    public function addressesOf(int $feedId): iterable
    {
        /** @var iterable<array{string, ?string}> */
        return $this->connection->iterateNumeric('SELECT article_id, url FROM article WHERE feed_id = :feed', [
            'feed' => $feedId,
        ]);
    }

    /**
     * Writes the targets in one transaction. An unchanged row is not written.
     *
     * @param list<array{string, ?string, ?string, bool}> $rows the id in 16 bytes of each article, its target, the key
     *                                                          of the target (App\Article\ArticleAddress) and whether
     *                                                          its address leaves the site of the feed
     */
    public function write(array $rows): void
    {
        $this->connection->transactional(function () use ($rows): void {
            foreach ($rows as [$id, $target, $targetKey, $leavesSite]) {
                $this->connection->executeStatement(<<<'SQL'
                    UPDATE article SET target_url = :target, target_key = :target_key, leaves_site = :leaves_site
                    WHERE article_id = :id AND (
                        target_url IS NOT :target OR target_key IS NOT :target_key OR leaves_site IS NOT :leaves_site
                    )
                    SQL, [
                    'target' => $target,
                    'target_key' => $targetKey,
                    'leaves_site' => $leavesSite,
                    'id' => $id,
                ], [
                    'target_key' => ParameterType::BINARY,
                    'leaves_site' => ParameterType::BOOLEAN,
                    'id' => ParameterType::BINARY,
                ]);
            }
        });
    }
}
