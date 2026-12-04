<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Entity\OpmlImportLine;
use App\Subscription\Import\ImportChoice;
use App\Subscription\Import\ImportLineState;
use App\Subscription\Import\ImportState;
use App\Subscription\Import\OpmlFeed;
use App\Subscription\Import\ReviewLine;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The lines of an import under review, read and written in SQL in batches: a file may list thousands of feeds.
 * OpmlImportLineRepository takes them from the validation on.
 *
 * @extends ServiceEntityRepository<OpmlImportLine>
 */
final class OpmlReviewRepository extends ServiceEntityRepository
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
     * Keeps the choices of the user for the lines of this import, while the account reviews it. A line of another
     * import keeps its choice.
     *
     * @param array<int, ImportChoice> $choices by line
     *
     * @return int the lines whose choice was kept
     */
    public function choose(Did $did, int $import, array $choices): int
    {
        $connection = $this->getEntityManager()->getConnection();
        $byChoice = [];
        foreach ($choices as $line => $choice) {
            $byChoice[$choice->value][] = $line;
        }

        return (int) $connection->transactional(static function () use ($connection, $did, $import, $byChoice): int {
            $kept = 0;
            foreach ($byChoice as $choice => $lines) {
                foreach (array_chunk($lines, FeedRepository::ROWS_PER_STATEMENT) as $chunk) {
                    $kept += (int) $connection->executeStatement(
                        'UPDATE opml_import_line SET choice = :choice WHERE opml_import_line_id IN (:lines) '
                        . 'AND opml_import_id = :import AND opml_import_id = ('
                        . self::IMPORT_UNDER_REVIEW
                        . ')',
                        [
                            'choice' => $choice,
                            'lines' => $chunk,
                            'import' => $import,
                            'did' => $did->value,
                            'review' => ImportState::Review->value,
                        ],
                        ['lines' => ArrayParameterType::INTEGER],
                    );
                }
            }

            return $kept;
        });
    }

    /**
     * @return ?int the import that the account reviews, if any
     */
    public function reviewOf(Did $did): ?int
    {
        $import = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne(self::IMPORT_UNDER_REVIEW, ['did' => $did->value, 'review' => ImportState::Review->value]);

        return false === $import ? null : (int) $import;
    }

    /**
     * @return int the lines of this import, or none when it is not the one that the account reviews
     */
    public function countReview(Did $did, int $import): int
    {
        return (int) $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne('SELECT COUNT(*) FROM opml_import_line WHERE opml_import_id = :import '
            . 'AND opml_import_id = ('
            . self::IMPORT_UNDER_REVIEW
            . ')', ['import' => $import, 'did' => $did->value, 'review' => ImportState::Review->value]);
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
}
