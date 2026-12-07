<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Entity\OpmlImportFolder;
use App\Feed\FeedAddress;
use App\Subscription\CategoryName;
use App\Subscription\Import\ImportLineState;
use App\Subscription\Import\ImportState;
use App\Subscription\Import\OpmlFeed;
use App\Subscription\Place;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The folders of the file of an import, which its page proposes as categories once it ends.
 *
 * @extends ServiceEntityRepository<OpmlImportFolder>
 */
final class OpmlImportFolderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OpmlImportFolder::class);
    }

    /**
     * Keeps the folders of every feed of the file, those that the account follows already included.
     *
     * @param list<OpmlFeed> $feeds
     */
    public function keep(int $import, array $feeds): void
    {
        $rows = [];
        foreach ($feeds as $feed) {
            foreach ($feed->folders as $folder) {
                $rows[] = [$import, $folder, $feed->address->recordKey()];
            }
        }

        $connection = $this->getEntityManager()->getConnection();
        foreach (array_chunk($rows, FeedRepository::ROWS_PER_STATEMENT) as $chunk) {
            $connection->executeStatement(
                'INSERT INTO opml_import_folder (opml_import_id, folder, feed_key) VALUES '
                    . implode(', ', array_fill(0, \count($chunk), value: '(?, ?, ?)')),
                array_merge(...$chunk),
            );
        }
    }

    /**
     * The folders of the import of the account, once it ended, with the feeds of each that the account follows now:
     * a feed ignored at the review, or that left since, takes no category.
     *
     * @return list<array{folder: string, feeds: int, public: int}> in the order of the file, without a folder of no
     *                                                              followed feed
     */
    public function proposalOf(Did $did): array
    {
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<'SQL'
                    SELECT opml_import_folder.folder, COUNT(*) AS feeds,
                        COUNT(CASE WHEN account_feed.place = :public THEN 1 END) AS public
                    FROM account
                    JOIN opml_import ON opml_import.account_id = account.account_id
                    JOIN opml_import_folder ON opml_import_folder.opml_import_id = opml_import.opml_import_id
                    JOIN feed ON feed.record_key = opml_import_folder.feed_key
                    JOIN account_feed ON account_feed.account_id = account.account_id
                        AND account_feed.feed_id = feed.feed_id
                    WHERE account.did = :did AND opml_import.state = :done
                    GROUP BY opml_import_folder.folder
                    ORDER BY MIN(opml_import_folder.opml_import_folder_id)
                    SQL,
                ['did' => $did->value, 'done' => ImportState::Done->value, 'public' => Place::Repository->value],
            );

        // A folder whose name a category cannot take is not proposed (App\Subscription\CategoryName).
        $proposal = array_map(static fn(array $row): array => [
            'folder' => (string) $row['folder'],
            'feeds' => (int) $row['feeds'],
            'public' => (int) $row['public'],
        ], $rows);

        return array_values(array_filter(
            $proposal,
            static fn(array $folder): bool => !CategoryName::isTooLong($folder['folder']),
        ));
    }

    /**
     * @param list<string> $folders
     *
     * @return array<string, list<string>> the folders among these that list each feed, by the key of the feed
     */
    public function foldersByFeed(Did $did, array $folders): array
    {
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(<<<'SQL'
                SELECT opml_import_folder.feed_key, opml_import_folder.folder FROM account
                JOIN opml_import ON opml_import.account_id = account.account_id
                JOIN opml_import_folder ON opml_import_folder.opml_import_id = opml_import.opml_import_id
                WHERE account.did = :did AND opml_import.state = :done AND opml_import_folder.folder IN (:folders)
                ORDER BY opml_import_folder.opml_import_folder_id
                SQL, [
                'did' => $did->value,
                'done' => ImportState::Done->value,
                'folders' => $folders,
            ], ['folders' => ArrayParameterType::STRING]);

        $byFeed = [];
        foreach ($rows as $row) {
            /** @var array{feed_key: string, folder: string} $row */
            $byFeed[$row['feed_key']][] = $row['folder'];
        }

        return $byFeed;
    }

    /**
     * The folders of the line follow the feed that its opening found, after a redirection or in a page of a site: they
     * named the address of the file.
     */
    public function followOpened(int $line, string $openedKey): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $row = $connection->fetchAssociative('SELECT opml_import_id, address FROM opml_import_line WHERE opml_import_line_id = :line AND state = :pending', [
            'line' => $line,
            'pending' => ImportLineState::Pending->value,
        ]);
        if (false === $row) {
            return;
        }

        /** @var array{opml_import_id: int, address: string} $row */
        $fileKey = FeedAddress::tryFrom($row['address'])?->recordKey();
        if (null === $fileKey || $fileKey === $openedKey) {
            return;
        }

        $connection->executeStatement('UPDATE opml_import_folder SET feed_key = :opened WHERE opml_import_id = :import AND feed_key = :file', [
            'opened' => $openedKey,
            'import' => $row['opml_import_id'],
            'file' => $fileKey,
        ]);
    }

    /**
     * The account chose: its folders go.
     */
    public function forget(Did $did): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(self::DELETE, ['did' => $did->value, 'done' => ImportState::Done->value]);
    }

    /**
     * Deletes the folders of the imports that a statement selects, before the imports: SQLite does not enforce the
     * foreign keys.
     *
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $types
     */
    public function removeOf(string $imports, array $parameters, array $types = []): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(
                "DELETE FROM opml_import_folder WHERE opml_import_id IN ({$imports})",
                $parameters,
                $types,
            );
    }

    /**
     * The folders of the import done, not those of a file under review sent from another tab meanwhile.
     */
    private const string DELETE = <<<'SQL'
        DELETE FROM opml_import_folder WHERE opml_import_id IN (
            SELECT opml_import_id FROM opml_import
            WHERE account_id = (SELECT account_id FROM account WHERE did = :did) AND state = :done
        )
        SQL;
}
