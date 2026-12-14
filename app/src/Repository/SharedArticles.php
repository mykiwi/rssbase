<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * The articles that a feed shares with another one, by the keys of their addresses (App\Article\ArticleAddress).
 */
final readonly class SharedArticles
{
    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @param list<string> $addressKeys the keys of the addresses of the articles of the other feed
     *
     * @return int how many of these addresses the feed published
     */
    public function count(int $feedId, array $addressKeys): int
    {
        if ([] === $addressKeys) {
            return 0;
        }

        // "+feed_id" keeps SQLite on the index of the keys: by the index of the feed, it would read every article of
        // the feed, thousands for some. Without the affinity of the column, the id must be bound as an integer.
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT address_key) FROM article WHERE address_key IN (:keys) AND +feed_id = :feed',
            ['feed' => $feedId, 'keys' => $addressKeys],
            ['feed' => ParameterType::INTEGER, 'keys' => ArrayParameterType::BINARY],
        );
    }
}
