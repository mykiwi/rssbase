<?php

declare(strict_types=1);

namespace App\Command\Bench;

use App\Feed\FeedAddress;
use App\Feed\Statistics\StatisticsRebuild;
use App\Repository\FeedRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\DependencyInjection\Attribute\When;

/**
 * The feeds of the bench database and their articles, as the readings write them (App\Command\BenchDatabaseCommand).
 */
#[When('dev')]
final readonly class BenchFeeds
{
    public function __construct(
        private Connection $connection,
        private FeedRepository $feeds,
    ) {}

    /**
     * Feeds of https://<prefix><index>.bench.test/, read 20 minutes ago, except the failing ones of the reader,
     * which fail for 5 days.
     *
     * @return array<int, int> the ids of the feeds, by their index from 0
     */
    public function add(string $prefix, int $count, \DateTimeImmutable $now): array
    {
        $addresses = [];
        for ($index = 0; $index < $count; ++$index) {
            $addresses[] = FeedAddress::tryFrom(
                "https://{$prefix}{$index}.bench.test/feed.xml",
            ) ?? throw new \LogicException('The address of a bench feed is valid.');
        }
        $this->feeds->addMissing($addresses, $now);

        $ids = [];
        foreach ($addresses as $index => $address) {
            $ids[$index] = (int) $this->connection->fetchOne('SELECT feed_id FROM feed WHERE url = ?', [
                $address->value,
            ]);
            $failing = Bench::READER_FEEDS === $prefix && FeedKind::Failing === FeedKind::of($index);
            $this->connection->executeStatement(
                <<<'SQL'
                    UPDATE feed SET title = :title, site_url = :site, last_fetched_at = :fetched,
                        last_succeeded_at = :succeeded, next_fetch_at = :next, failure = :failure,
                        failure_cause = :cause, failures = :failures, failing_since = :failing_since
                    WHERE feed_id = :feed
                    SQL,
                [
                    'title' => "{$prefix} {$index}",
                    'site' => "https://{$prefix}{$index}.bench.test/",
                    'fetched' => Bench::date($now->modify('-20 minutes')),
                    'succeeded' => Bench::date($now->modify($failing ? '-5 days' : '-20 minutes')),
                    'next' => Bench::date($now->modify('+40 minutes')),
                    'failure' => $failing ? 'unreachable' : null,
                    'cause' => $failing ? 'timeout' : null,
                    'failures' => $failing ? 6 : 0,
                    'failing_since' => $failing ? Bench::date($now->modify('-5 days')) : null,
                    'feed' => $ids[$index],
                ],
            );
        }

        return $ids;
    }

    /**
     * Articles of a feed, one every $days / $count days up to $last, with ids of UUIDv7 as the readings give them.
     */
    public function addArticles(int $feedId, int $count, int $days, \DateTimeImmutable $last): void
    {
        if (0 === $count) {
            return;
        }

        $this->connection->executeStatement(<<<'SQL'
            WITH RECURSIVE n(i) AS (SELECT 0 UNION ALL SELECT i + 1 FROM n WHERE i + 1 < :count),
            dated AS (SELECT i, datetime(:last, printf('-%d seconds', i * :spacing)) AS published FROM n)
            INSERT INTO article (article_id, identity, url, title, published_at, first_seen_at, feed_id,
                address_key, leaves_site, reading_minutes)
            SELECT unhex(
                    printf('%012x', CAST((julianday(published) - 2440587.5) * 86400000 AS INTEGER)) || '7'
                    || substr(hex(randomblob(2)), 2) || '8' || substr(hex(randomblob(8)), 2)
                ),
                randomblob(32), feed.site_url || 'posts/' || i, 'Post ' || i || ' of ' || feed.title,
                published, published, feed.feed_id, randomblob(16), 0, 1 + i % 12
            FROM dated JOIN feed ON feed.feed_id = :feed
            SQL, [
            'count' => $count,
            'last' => Bench::date($last),
            'spacing' => intdiv($days * 86_400, $count),
            'feed' => $feedId,
        ], ['count' => ParameterType::INTEGER, 'spacing' => ParameterType::INTEGER, 'feed' => ParameterType::INTEGER]);
        $this->connection->executeStatement(
            'UPDATE feed SET entry_count = MIN(20, :count) WHERE feed_id = :feed',
            ['count' => $count, 'feed' => $feedId],
            ['count' => ParameterType::INTEGER, 'feed' => ParameterType::INTEGER],
        );
    }

    /**
     * An article of the zero date of Unix, which the statistics leave out.
     */
    public function addEpochArticle(int $feedId): void
    {
        $this->connection->executeStatement(<<<'SQL'
            INSERT INTO article (article_id, identity, url, title, published_at, first_seen_at, feed_id,
                address_key, leaves_site)
            SELECT unhex('00000000000070008000' || hex(randomblob(6))), randomblob(32), site_url || 'epoch',
                'Epoch', '1970-01-01 00:00:00', '1970-01-01 00:00:00', feed_id, randomblob(16), 0
            FROM feed WHERE feed_id = :feed
            SQL, ['feed' => $feedId], ['feed' => ParameterType::INTEGER]);
    }

    /**
     * Every 25th article of the sources has a copy with its address in one of the relays, 2 hours later.
     *
     * @param list<int> $sources
     * @param list<int> $relays
     */
    public function addRelays(array $sources, array $relays): void
    {
        $this->connection->executeStatement(<<<SQL
            INSERT INTO article (article_id, identity, url, title, published_at, first_seen_at, feed_id,
                address_key, leaves_site, reading_minutes)
            SELECT unhex(substr(hex(article_id), 1, 16) || hex(randomblob(8))), randomblob(32), url, title,
                datetime(published_at, '+2 hours'), datetime(published_at, '+2 hours'),
                json_extract(:relays, '$[' || (rowid % :relay_count) || ']'), address_key, 1, reading_minutes
            FROM article
            WHERE feed_id IN ({$this->list($sources)}) AND rowid % 25 = 0
            SQL, [
            'relays' => json_encode($relays, \JSON_THROW_ON_ERROR),
            'relay_count' => \count($relays),
        ], ['relay_count' => ParameterType::INTEGER]);
    }

    /**
     * The aggregators relay every 60th article of the other feeds, 30 minutes later: their entries keep it as their
     * target, as App\Article\ArticleTarget finds it.
     *
     * @param list<int> $aggregators
     */
    public function addAggregatorEntries(array $aggregators): void
    {
        $this->connection->executeStatement(<<<SQL
            INSERT INTO article (article_id, identity, url, title, published_at, first_seen_at, feed_id,
                address_key, target_url, target_key, leaves_site)
            SELECT unhex(substr(hex(article_id), 1, 16) || hex(randomblob(8))), randomblob(32),
                'https://aggregator.bench.test/item/' || rowid, title,
                datetime(published_at, '+30 minutes'), datetime(published_at, '+30 minutes'),
                json_extract(:aggregators, '$[' || (rowid % :aggregator_count) || ']'),
                randomblob(16), url, address_key, 0
            FROM article
            WHERE feed_id NOT IN ({$this->list($aggregators)}) AND leaves_site = 0 AND rowid % 60 = 0
            SQL, [
            'aggregators' => json_encode($aggregators, \JSON_THROW_ON_ERROR),
            'aggregator_count' => \count($aggregators),
        ], ['aggregator_count' => ParameterType::INTEGER]);
    }

    /**
     * 24 readings a day for 120 days, for 30 days only for the feeds $recent, failed for the last 5 days for the
     * feeds $failing. Then the statistics of the articles of every feed.
     *
     * @param list<int> $feeds
     * @param list<int> $recent
     * @param list<int> $failing
     */
    public function addReadings(array $feeds, array $recent, array $failing, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            <<<SQL
                WITH RECURSIVE n(i) AS (SELECT 0 UNION ALL SELECT i + 1 FROM n WHERE i + 1 < 120)
                INSERT INTO feed_reading_day (feed_id, day, reading_count, unreachable_count)
                SELECT feed.feed_id, date(:today, '-' || n.i || ' days'), 24,
                    CASE WHEN feed.feed_id IN ({$this->list($failing)}) AND n.i < 5 THEN 24 ELSE 0 END
                FROM feed CROSS JOIN n
                WHERE feed.feed_id IN ({$this->list($feeds)})
                    AND (feed.feed_id NOT IN ({$this->list($recent)}) OR n.i < 30)
                SQL,
            ['today' => $now->format('Y-m-d')],
        );
        StatisticsRebuild::run($this->connection);
    }

    /**
     * @param list<int> $ids
     */
    private function list(array $ids): string
    {
        return [] === $ids ? 'NULL' : implode(', ', $ids);
    }
}
