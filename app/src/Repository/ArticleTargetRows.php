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
     * Writes the targets in one transaction. An unchanged target is not written.
     *
     * @param list<array{string, ?string}> $targets the id in 16 bytes of each article and its target
     */
    public function write(array $targets): void
    {
        $this->connection->transactional(function () use ($targets): void {
            foreach ($targets as [$id, $target]) {
                $this->connection->executeStatement(
                    'UPDATE article SET target_url = :target WHERE article_id = :id AND target_url IS NOT :target',
                    ['target' => $target, 'id' => $id],
                    ['id' => ParameterType::BINARY],
                );
            }
        });
    }
}
