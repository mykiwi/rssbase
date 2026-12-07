<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Entity\OpmlImportLine;
use App\Feed\Feed;
use App\Feed\FeedAddress;
use App\Feed\FeedFailure;
use App\Feed\FeedTitle;
use App\Subscription\Import\ImportChoice;
use App\Subscription\Import\ImportLineState;
use App\Subscription\Import\ImportState;
use App\Subscription\Import\PendingLine;
use App\Subscription\Import\ReadyLine;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The lines of the imports, read and written in SQL in batches: a file may list thousands of feeds.
 *
 * @extends ServiceEntityRepository<OpmlImportLine>
 */
final class OpmlImportLineRepository extends ServiceEntityRepository
{
    private const string RUNNING_IMPORT = <<<'SQL'
        SELECT opml_import.opml_import_id FROM opml_import
        JOIN account ON account.account_id = opml_import.account_id
        WHERE account.did = :did AND opml_import.state = :running
        SQL;

    public function __construct(
        ManagerRegistry $registry,
        private readonly OpmlImportFolderRepository $folders,
    ) {
        parent::__construct($registry, OpmlImportLine::class);
    }

    public function findPending(int $line): ?PendingLine
    {
        /** @var array{address: string, choice: string}|false $row */
        $row = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAssociative('SELECT address, choice FROM opml_import_line WHERE opml_import_line_id = :line AND state = :pending', [
                'line' => $line,
                'pending' => ImportLineState::Pending->value,
            ]);

        return false === $row ? null : new PendingLine($line, $row['address'], ImportChoice::from($row['choice']));
    }

    /**
     * The feed that the opening found, with its title, or the title of the file when it gives none.
     */
    public function markOpened(int $line, Feed $feed): void
    {
        $this->folders->followOpened($line, $feed->address->recordKey());
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(
                <<<'SQL'
                    UPDATE opml_import_folder SET feed_key = :key
                    WHERE (opml_import_id, feed_key) = (
                        SELECT opml_import_id, feed_key FROM opml_import_line
                        WHERE opml_import_line_id = :line AND state = :pending
                    )
                    SQL,
                [
                    'key' => $feed->address->recordKey(),
                    'line' => $line,
                    'pending' => ImportLineState::Pending->value,
                ],
            );
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(
                <<<'SQL'
                    UPDATE opml_import_line
                    SET state = :opened, feed_key = :key, feed_address = :address, feed_title = COALESCE(:title, title),
                        site_url = :site
                    WHERE opml_import_line_id = :line AND state = :pending
                    SQL,
                [
                    'opened' => ImportLineState::Opened->value,
                    'key' => $feed->address->recordKey(),
                    'address' => $feed->address->value,
                    'title' => FeedTitle::of($feed->title),
                    'site' => $feed->siteUrl,
                    'line' => $line,
                    'pending' => ImportLineState::Pending->value,
                ],
            );
    }

    /**
     * The feed did not answer: it is followed all the same, under the address and the title of the file.
     */
    public function markFailed(int $line, string $feedKey, FeedFailure $failure): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(
                <<<'SQL'
                    UPDATE opml_import_line
                    SET state = :failed, feed_key = :key, feed_address = address, feed_title = title, failure = :failure
                    WHERE opml_import_line_id = :line AND state = :pending
                    SQL,
                [
                    'failed' => ImportLineState::Failed->value,
                    'key' => $feedKey,
                    'failure' => $failure->value,
                    'line' => $line,
                    'pending' => ImportLineState::Pending->value,
                ],
            );
    }

    /**
     * @return list<ReadyLine> the opened lines of the running import of the account, in the order of the file
     */
    public function findReady(Did $did, int $limit): array
    {
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(<<<'SQL'
                SELECT line.opml_import_line_id, line.position, line.choice, line.state, line.feed_address,
                    line.feed_title, line.site_url, opml_import.created_at
                FROM account
                JOIN opml_import ON opml_import.account_id = account.account_id
                JOIN opml_import_line AS line ON line.opml_import_id = opml_import.opml_import_id
                WHERE account.did = :did AND opml_import.state = :running AND line.state IN (:opened, :failed)
                ORDER BY line.position
                LIMIT :limit
                SQL, [
                'did' => $did->value,
                'running' => ImportState::Running->value,
                'opened' => ImportLineState::Opened->value,
                'failed' => ImportLineState::Failed->value,
                'limit' => $limit,
            ], ['limit' => ParameterType::INTEGER]);

        $lines = [];
        foreach ($rows as $row) {
            /** @var array{opml_import_line_id: int|string, position: int|string, choice: string, state: string, feed_address: ?string, feed_title: ?string, site_url: ?string, created_at: string} $row */
            $feed = FeedAddress::tryFrom($row['feed_address'] ?? '');
            if (null !== $feed) {
                $lines[] = new ReadyLine(
                    (int) $row['opml_import_line_id'],
                    ImportChoice::from($row['choice']),
                    ImportLineState::Failed->value === $row['state'],
                    new Feed($feed, $row['feed_title'], $row['site_url']),
                    new \DateTimeImmutable($row['created_at'], new \DateTimeZone('UTC'))->modify(\sprintf(
                        '-%d milliseconds',
                        (int) $row['position'],
                    )),
                );
            }
        }

        return $lines;
    }

    /**
     * Whether the worker still has lines of the running import of the account to open.
     */
    public function hasPending(Did $did): bool
    {
        return false !== $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne('SELECT 1 FROM opml_import_line WHERE opml_import_id = ('
            . self::RUNNING_IMPORT
            . ') '
            . 'AND state = :pending LIMIT 1', [
                'did' => $did->value,
                'running' => ImportState::Running->value,
                'pending' => ImportLineState::Pending->value,
            ]);
    }

    /**
     * Takes the next lines of the running import of the account that have not gone to the worker yet, in the order of
     * the file.
     *
     * @return list<int>
     */
    public function takeNext(Did $did, \DateTimeImmutable $now, int $count): array
    {
        return $this->take('requested_at IS NULL', ['did' => $did->value, 'now' => $now, 'count' => $count]);
    }

    /**
     * Takes again the lines of the running import of the account that wait for the worker, when none went to it after
     * this date: their messages were lost, or the next ones never left.
     *
     * @return list<int>
     */
    public function takeLost(Did $did, \DateTimeImmutable $before, \DateTimeImmutable $now, int $count): array
    {
        return $this->take('(requested_at IS NULL OR requested_at <= :before) AND NOT EXISTS ('
        . 'SELECT 1 FROM opml_import_line AS sent WHERE sent.opml_import_id = opml_import_line.opml_import_id '
        . 'AND sent.state = :pending AND sent.requested_at > :before)', [
            'did' => $did->value,
            'now' => $now,
            'count' => $count,
            'before' => $before,
        ]);
    }

    /**
     * @param array{did: string, now: \DateTimeImmutable, count: int, before?: \DateTimeImmutable} $parameters
     *
     * @return list<int>
     */
    private function take(string $condition, array $parameters): array
    {
        return array_map(
            intval(...),
            $this
                ->getEntityManager()
                ->getConnection()
                ->fetchFirstColumn(
                    'UPDATE opml_import_line SET requested_at = :now WHERE opml_import_line_id IN ('
                    . 'SELECT opml_import_line_id FROM opml_import_line WHERE opml_import_id = ('
                    . self::RUNNING_IMPORT
                    . ") AND state = :pending AND {$condition} ORDER BY position LIMIT :count"
                    . ') RETURNING opml_import_line_id',
                    [
                        ...$parameters,
                        'running' => ImportState::Running->value,
                        'pending' => ImportLineState::Pending->value,
                    ],
                    [
                        'now' => Types::DATETIME_IMMUTABLE,
                        'before' => Types::DATETIME_IMMUTABLE,
                        'count' => Types::INTEGER,
                    ],
                ),
        );
    }

    /**
     * Removes lines whose feed is in the account: their addresses may hold a secret.
     *
     * @param list<int> $lines
     */
    public function remove(array $lines): void
    {
        $connection = $this->getEntityManager()->getConnection();
        foreach (array_chunk($lines, FeedRepository::ROWS_PER_STATEMENT) as $chunk) {
            $connection->executeStatement(
                'DELETE FROM opml_import_line WHERE opml_import_line_id IN (:lines)',
                ['lines' => $chunk],
                ['lines' => ArrayParameterType::INTEGER],
            );
        }
    }
}
