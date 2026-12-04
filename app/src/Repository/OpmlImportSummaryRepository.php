<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Entity\OpmlImport;
use App\Feed\FeedFailure;
use App\Subscription\Import\ImportCounts;
use App\Subscription\Import\ImportLineState;
use App\Subscription\Import\ImportState;
use App\Subscription\Import\ImportSummary;
use App\Subscription\Place;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * What the running import of an account wrote, and its summary once it ends, read and written in SQL by the DID of its
 * account.
 *
 * @extends ServiceEntityRepository<OpmlImport>
 */
final class OpmlImportSummaryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OpmlImport::class);
    }

    public function summaryOf(Did $did): ?ImportSummary
    {
        /** @var array{state: string, followed_public: int|string, followed_private: int|string, kept_locally: int|string, already_followed: int|string, failing_keys: string, pending: int|string, ready: int|string}|false $row */
        $row = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAssociative(
                <<<'SQL'
                    SELECT opml_import.state, opml_import.followed_public, opml_import.followed_private,
                        opml_import.kept_locally, opml_import.already_followed, opml_import.failing_keys,
                        (
                            SELECT COUNT(*) FROM opml_import_line
                            WHERE opml_import_line.opml_import_id = opml_import.opml_import_id
                            AND opml_import_line.state = :pending
                        ) AS pending,
                        (
                            SELECT COUNT(*) FROM opml_import_line
                            WHERE opml_import_line.opml_import_id = opml_import.opml_import_id
                            AND opml_import_line.state IN (:opened, :failed)
                        ) AS ready
                    FROM opml_import JOIN account ON account.account_id = opml_import.account_id
                    WHERE account.did = :did
                    SQL,
                [
                    'pending' => ImportLineState::Pending->value,
                    'opened' => ImportLineState::Opened->value,
                    'failed' => ImportLineState::Failed->value,
                    'did' => $did->value,
                ],
            );
        if (false === $row) {
            return null;
        }

        return new ImportSummary(
            ImportState::from($row['state']),
            new ImportCounts(
                (int) $row['followed_public'],
                (int) $row['followed_private'],
                (int) $row['kept_locally'],
                (int) $row['already_followed'],
            ),
            self::keys(json_decode($row['failing_keys'], associative: true)),
            (int) $row['pending'],
            (int) $row['ready'],
        );
    }

    public function countAlreadyFollowed(Did $did, int $count): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                UPDATE opml_import SET already_followed = already_followed + :count
                WHERE account_id = (SELECT account_id FROM account WHERE did = :did)
                SQL, ['count' => $count, 'did' => $did->value], ['count' => Types::INTEGER]);
    }

    /**
     * Counts the subscriptions that the import wrote in a place, and keeps the keys of those whose feed did not answer.
     *
     * @param list<string> $failingKeys
     */
    public function countWritten(Did $did, Place $place, int $count, array $failingKeys): void
    {
        $column = match ($place) {
            Place::Repository => 'followed_public',
            Place::Space => 'followed_private',
            Place::Local => 'kept_locally',
        };

        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<SQL
                UPDATE opml_import SET {$column} = {$column} + :count, failing_keys = (
                    SELECT json_group_array(value) FROM (
                        SELECT value FROM json_each(opml_import.failing_keys)
                        UNION ALL SELECT value FROM json_each(:failing)
                    )
                )
                WHERE account_id = (SELECT account_id FROM account WHERE did = :did)
                SQL, [
                'count' => $count,
                'failing' => json_encode($failingKeys, \JSON_THROW_ON_ERROR),
                'did' => $did->value,
            ], ['count' => Types::INTEGER]);
    }

    /**
     * The running import of the account ends once it has no line left: it keeps its summary until the next one.
     */
    public function finishIfDone(Did $did, \DateTimeImmutable $now): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                UPDATE opml_import SET state = :done, finished_at = :now
                WHERE state = :running AND account_id = (SELECT account_id FROM account WHERE did = :did)
                AND NOT EXISTS (
                    SELECT 1 FROM opml_import_line WHERE opml_import_line.opml_import_id = opml_import.opml_import_id
                )
                SQL, [
                'done' => ImportState::Done->value,
                'now' => $now,
                'running' => ImportState::Running->value,
                'did' => $did->value,
            ], ['now' => Types::DATETIME_IMMUTABLE]);
    }

    /**
     * The feeds of the account among these whose last reading failed, with their title in the account, as the summary
     * of an import lists them.
     *
     * @param list<string> $feedKeys
     *
     * @return list<array{title: string, failure: FeedFailure}>
     */
    public function findFailingAmong(Did $did, array $feedKeys): array
    {
        if ([] === $feedKeys) {
            return [];
        }

        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(<<<'SQL'
                SELECT COALESCE(account_feed.title, feed.title, feed.url) AS title, feed.failure FROM account
                JOIN account_feed ON account_feed.account_id = account.account_id
                JOIN feed ON feed.feed_id = account_feed.feed_id
                WHERE account.did = :did AND feed.record_key IN (:keys) AND feed.failure IS NOT NULL
                ORDER BY title
                SQL, ['did' => $did->value, 'keys' => $feedKeys], ['keys' => ArrayParameterType::STRING]);

        $failing = [];
        foreach ($rows as $row) {
            /** @var array{title: string, failure: string} $row */
            $failing[] = ['title' => $row['title'], 'failure' => FeedFailure::from($row['failure'])];
        }

        return $failing;
    }

    /**
     * @return list<string>
     */
    private static function keys(mixed $decoded): array
    {
        return \is_array($decoded) ? array_values(array_filter($decoded, \is_string(...))) : [];
    }
}
