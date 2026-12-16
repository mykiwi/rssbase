<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;

/**
 * The feeds that the pages of the articles relayed by a feed announce (App\Feed\Announced\), as the worker looks for
 * them and keeps them in article.announced_feeds. The page of an article is the one that its line shows to a reader who
 * puts its feed in the category "aggregator": its target, else the address of its entry. Only an article whose page
 * leaves the site of its feed has one to look at.
 */
final readonly class AnnouncedFeedRows
{
    private const string PENDING = <<<'SQL'
        article.feed_id = :feed AND article.published_at >= :since AND article.announced_feeds IS NULL
            AND (article.leaves_site = 1 OR article.target_url IS NOT NULL)
        SQL;

    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * Whether an article of the feed published since this date waits for its search.
     */
    public function hasPending(int $feedId, \DateTimeImmutable $since): bool
    {
        $pending = self::PENDING;

        return false !== $this->connection->fetchOne(
            "SELECT 1 FROM article WHERE {$pending} LIMIT 1",
            ['feed' => $feedId, 'since' => $since],
            ['since' => Types::DATETIME_IMMUTABLE],
        );
    }

    /**
     * The articles of the feed published since this date that wait for their search, the most recent first.
     *
     * @return list<array{id: string, page: string, pageKey: ?string, feedSite: string}> the id in 16 bytes, the page,
     *                                                                               its key, and the site of the feed
     */
    public function pending(int $feedId, \DateTimeImmutable $since, int $limit): array
    {
        $pending = self::PENDING;
        /** @var list<array{article_id: string, page: string, page_key: ?string, feed_site: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<SQL
            SELECT article.article_id, COALESCE(article.target_url, article.url) AS page,
                CASE WHEN article.target_url IS NOT NULL THEN article.target_key ELSE article.address_key END
                    AS page_key,
                COALESCE(feed.site_url, feed.url) AS feed_site
            FROM article JOIN feed ON feed.feed_id = article.feed_id
            WHERE {$pending}
            ORDER BY article.published_at DESC
            LIMIT {$limit}
            SQL, ['feed' => $feedId, 'since' => $since], ['since' => Types::DATETIME_IMMUTABLE]);

        return array_map(static fn(array $row): array => [
            'id' => $row['article_id'],
            'page' => $row['page'],
            'pageKey' => $row['page_key'],
            'feedSite' => $row['feed_site'],
        ], $rows);
    }

    /**
     * The feeds already found for these pages, from another copy of their articles: the same article relayed by
     * another feed, or another entry of the feed.
     *
     * @param list<string> $pageKeys
     *
     * @return array<string, list<array{url: string, title: string}>> by key of page, in hexadecimal: a key of 16
     *                                                                bytes would make an integer of a key of PHP
     */
    public function searched(array $pageKeys): array
    {
        if ([] === $pageKeys) {
            return [];
        }

        // Each branch reads one index of the keys: the one of the targets is partial, which "IN" satisfies.
        /** @var array<string, string> $rows */
        $rows = $this->connection->fetchAllKeyValue(<<<'SQL'
            SELECT target_key, announced_feeds FROM article
            WHERE target_key IN (:keys) AND announced_feeds IS NOT NULL
            UNION ALL
            SELECT address_key, announced_feeds FROM article
            WHERE address_key IN (:keys) AND target_url IS NULL AND announced_feeds IS NOT NULL
            SQL, ['keys' => $pageKeys], ['keys' => ArrayParameterType::BINARY]);

        $found = [];
        foreach ($rows as $key => $feeds) {
            /** @var list<array{url: string, title: string}> $decoded */
            $decoded = json_decode($feeds, associative: true, flags: \JSON_THROW_ON_ERROR);
            $found[bin2hex($key)] = $decoded;
        }

        return $found;
    }

    /**
     * @param array<string, list<array{url: string, title: string}>> $feeds the feeds of each article, by its id in
     *                                                                       hexadecimal
     */
    public function write(array $feeds): void
    {
        $this->connection->transactional(function () use ($feeds): void {
            foreach ($feeds as $id => $found) {
                $this->connection->executeStatement(
                    'UPDATE article SET announced_feeds = :feeds WHERE article_id = :id',
                    [
                        'feeds' => json_encode(
                            $found,
                            \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE,
                        ),
                        'id' => hex2bin($id),
                    ],
                    ['id' => ParameterType::BINARY],
                );
            }
        });
    }
}
