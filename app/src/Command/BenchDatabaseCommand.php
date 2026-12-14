<?php

declare(strict_types=1);

namespace App\Command;

use App\Command\Bench\Bench;
use App\Command\Bench\BenchFeeds;
use App\Command\Bench\BenchReaders;
use App\Command\Bench\FeedKind;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\When;

/**
 * A database at the scale of production, to measure the plans and the durations of the queries: a reader who follows
 * 650 feeds, about 250,000 articles, 20,000 unread articles and a year of reading, copies of articles in several feeds,
 * a category "aggregator", old addresses of feeds, silent and failing feeds, and other readers. The rows go through
 * the columns of the migrated tables, as the readings write them, and through ArticleCopy for the copies. No ANALYZE:
 * production has no statistics of SQLite, and its planner chooses without them.
 */
#[When('dev')]
#[AsCommand(
    name: 'app:bench:database',
    description: 'Fills an empty database with feeds, articles and readers at the scale of production',
    help: 'Run it through <info>castor bench:database</info>, which migrates a new var/data_bench.db first.',
)]
final readonly class BenchDatabaseCommand
{
    private const int READER_FEEDS = 650;

    /** Feeds that only the other readers follow. */
    private const int OTHER_FEEDS = 350;

    /** Old addresses of feeds of the reader, which the screen "Edit" replaced (moved_feed). */
    private const int MOVED_FEEDS = 10;

    private const int OTHER_READERS = 50;

    private const int FEEDS_OF_OTHER_READERS = 40;

    public function __construct(
        private Connection $connection,
        private BenchFeeds $feeds,
        private BenchReaders $readers,
        private ClockInterface $clock,
    ) {}

    public function __invoke(SymfonyStyle $io): int
    {
        if (0 !== (int) $this->connection->fetchOne('SELECT COUNT(*) FROM feed')) {
            $io->error('The database holds feeds: the command fills an empty one, as castor bench:database does.');

            return Command::FAILURE;
        }

        $now = $this->clock->now();
        $this->connection->executeStatement('PRAGMA synchronous = OFF');
        $this->connection->transactional(function () use ($now, $io): void {
            $io->text('Feeds and articles...');
            $followed = $this->feeds->add(Bench::READER_FEEDS, self::READER_FEEDS, $now);
            $others = $this->feeds->add('other', self::OTHER_FEEDS, $now);
            $moved = $this->feeds->add('old', self::MOVED_FEEDS, $now);
            $this->addArticles($followed, $others, $moved, $now);

            $io->text('The readers...');
            $this->readers->addReader($followed, $moved, $now);
            $this->readers->addOthers(
                self::OTHER_READERS,
                self::FEEDS_OF_OTHER_READERS,
                [...array_values($followed), ...array_values($others)],
                $now,
            );
            $this->readers->showCopies();
        });

        $this->report($io, $now);

        return Command::SUCCESS;
    }

    /**
     * @param array<int, int> $followed
     * @param array<int, int> $others
     * @param array<int, int> $moved
     */
    private function addArticles(array $followed, array $others, array $moved, \DateTimeImmutable $now): void
    {
        foreach ($followed as $index => $feedId) {
            $kind = FeedKind::of($index);
            $last = $now->modify(\sprintf('-%d days', $kind->quietDays($index)))->modify('-1 hour');
            $this->feeds->addArticles($feedId, $kind->articles(), 365, $last);
        }
        foreach ([...$others, ...$moved] as $feedId) {
            $this->feeds->addArticles($feedId, 100, 365, $now->modify('-1 hour'));
        }
        $this->feeds->addEpochArticle($followed[15]);

        /** @param \Closure(int): bool $kept */
        $of = static fn(\Closure $kept): array => array_values(array_filter($followed, $kept, \ARRAY_FILTER_USE_KEY));
        $this->feeds->addRelays($of(static fn(int $index): bool => \in_array(
            FeedKind::of($index),
            [FeedKind::Active, FeedKind::Regular],
            strict: true,
        )), $of(static fn(int $index): bool => 20 === ($index % 40)));
        $this->feeds->addAggregatorEntries($of(static fn(int $index): bool => 0 === ($index % 40)));
        $this->feeds->addReadings(
            [...array_values($followed), ...array_values($others), ...array_values($moved)],
            $of(static fn(int $index): bool => 39 === ($index % 40)),
            $of(static fn(int $index): bool => FeedKind::Failing === FeedKind::of($index)),
            $now,
        );
    }

    private function report(SymfonyStyle $io, \DateTimeImmutable $now): void
    {
        /** @param array<string, string> $parameters */
        $count = fn(string $sql, array $parameters = []): int => (int) $this->connection->fetchOne($sql, $parameters);
        $reader = ['did' => Bench::READER];
        $rows = 'FROM account_article JOIN account USING (account_id) WHERE account.did = :did';
        $copies = $count("SELECT COUNT(*) {$rows} AND other_copies > 0", $reader);
        if (0 === $copies) {
            throw new \LogicException('No row of the reader has other copies: the keys of the copies do not match.');
        }

        $io->table(['', 'Rows'], [
            ['Feeds', $count('SELECT COUNT(*) FROM feed')],
            ['Articles', $count('SELECT COUNT(*) FROM article')],
            [
                '... relayed or in "aggregator"',
                $count('SELECT COUNT(*) FROM article WHERE leaves_site = 1 OR target_key IS NOT NULL'),
            ],
            ['Days of articles (feed_day)', $count('SELECT COUNT(*) FROM feed_day')],
            ['Days of readings (feed_reading_day)', $count('SELECT COUNT(*) FROM feed_reading_day')],
            ['Readers', $count('SELECT COUNT(*) FROM account')],
            ['Rows of the read state', $count('SELECT COUNT(*) FROM account_article')],
            [
                'Feeds of the reader',
                $count(
                    'SELECT COUNT(*) FROM account_feed JOIN account USING (account_id) WHERE account.did = :did',
                    $reader,
                ),
            ],
            ['Unread articles of the reader', $count("SELECT COUNT(*) {$rows} AND unread = 1", $reader)],
            ['Read articles of the reader', $count("SELECT COUNT(*) {$rows} AND read_at IS NOT NULL", $reader)],
            [
                '... unread or read, published in the last 30 days',
                $count("SELECT COUNT(*) {$rows} AND (unread = 1 OR read_at IS NOT NULL) AND published_at >= :since", [
                    ...$reader,
                    'since' => Bench::date($now->modify('-30 days')),
                ]),
            ],
            ['Rows of a shelf alone', $count("SELECT COUNT(*) {$rows} AND unread = 0 AND read_at IS NULL", $reader)],
            ['Rows of the reader with other copies', $copies],
        ]);
        $io->success(\sprintf('The bench database is ready, for the reader %s.', Bench::READER));
    }
}
