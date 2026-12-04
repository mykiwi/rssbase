<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Entity\OpmlImportLine;
use App\Feed\Feed;
use App\Feed\FeedFailure;
use App\Feed\FeedTitle;
use App\Subscription\Import\ImportChoice;
use App\Subscription\Import\ImportLineState;
use App\Subscription\Import\ImportState;
use App\Subscription\Import\OpmlFeed;
use App\Subscription\Import\PendingLine;
use App\Subscription\Import\ReviewLine;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The lines of the imports, read and written in SQL in batches: a file may list thousands of feeds.
 *
 * @extends ServiceEntityRepository<OpmlImportLine>
 */
final class OpmlImportLineRepository extends ServiceEntityRepository
{
    private const string IMPORT_UNDER_REVIEW = <<<'SQL'
        SELECT opml_import.opml_import_id FROM opml_import
        JOIN account ON account.account_id = opml_import.account_id
        WHERE account.did = :did AND opml_import.state = :review
        SQL;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OpmlImportLine::class);
    }

    /**
     * @param non-empty-list<OpmlFeed> $feeds in the order of the file
     */
    public function addReview(int $import, array $feeds): void
    {
        $connection = $this->getEntityManager()->getConnection();
        foreach (array_chunk($feeds, FeedRepository::ROWS_PER_STATEMENT, preserve_keys: true) as $chunk) {
            $values = [];
            $types = [];
            foreach ($chunk as $position => $feed) {
                array_push(
                    $values,
                    $import,
                    $position,
                    $feed->folder,
                    $feed->title,
                    $feed->address->value,
                    ImportChoice::Public->value,
                    ImportLineState::Review->value,
                );
                array_push(
                    $types,
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                    ParameterType::STRING,
                    ParameterType::STRING,
                    ParameterType::STRING,
                    ParameterType::STRING,
                    ParameterType::STRING,
                );
            }

            $connection->executeStatement(
                'INSERT INTO opml_import_line (opml_import_id, position, folder, title, address, choice, state) VALUES '
                    . implode(', ', array_fill(0, \count($chunk), value: '(?, ?, ?, ?, ?, ?, ?)')),
                $values,
                $types,
            );
        }
    }

    /**
     * @return list<ReviewLine> in the order of the file
     */
    public function findReview(Did $did): array
    {
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative('SELECT opml_import_line_id, folder, title, address, choice FROM opml_import_line '
            . 'WHERE opml_import_id = ('
            . self::IMPORT_UNDER_REVIEW
            . ') ORDER BY position', ['did' => $did->value, 'review' => ImportState::Review->value]);

        $lines = [];
        foreach ($rows as $row) {
            /** @var array{opml_import_line_id: int|string, folder: ?string, title: ?string, address: string, choice: string} $row */
            $lines[] = new ReviewLine(
                (int) $row['opml_import_line_id'],
                $row['folder'],
                $row['title'],
                $row['address'],
                ImportChoice::from($row['choice']),
            );
        }

        return $lines;
    }

    /**
     * Keeps the choices of the user for the lines of the import that the account reviews. A line of another import
     * keeps its choice.
     *
     * @param array<int, ImportChoice> $choices by line
     */
    public function choose(Did $did, array $choices): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $byChoice = [];
        foreach ($choices as $line => $choice) {
            $byChoice[$choice->value][] = $line;
        }

        $connection->transactional(static function () use ($connection, $did, $byChoice): void {
            foreach ($byChoice as $choice => $lines) {
                foreach (array_chunk($lines, FeedRepository::ROWS_PER_STATEMENT) as $chunk) {
                    $connection->executeStatement(
                        'UPDATE opml_import_line SET choice = :choice WHERE opml_import_line_id IN (:lines) '
                        . 'AND opml_import_id = ('
                        . self::IMPORT_UNDER_REVIEW
                        . ')',
                        [
                            'choice' => $choice,
                            'lines' => $chunk,
                            'did' => $did->value,
                            'review' => ImportState::Review->value,
                        ],
                        ['lines' => ArrayParameterType::INTEGER],
                    );
                }
            }
        });
    }

    /**
     * Whether the import that the account reviews holds a private line: its validation needs the library.
     */
    public function reviewHasPrivate(Did $did): bool
    {
        return false !== $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne('SELECT 1 FROM opml_import_line WHERE opml_import_id = ('
            . self::IMPORT_UNDER_REVIEW
            . ') '
            . 'AND choice = :private LIMIT 1', [
                'did' => $did->value,
                'review' => ImportState::Review->value,
                'private' => ImportChoice::Private->value,
            ]);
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
}
