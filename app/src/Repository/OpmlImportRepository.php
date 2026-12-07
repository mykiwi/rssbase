<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Entity\OpmlImport;
use App\Subscription\Import\ImportChoice;
use App\Subscription\Import\ImportLineState;
use App\Subscription\Import\ImportState;
use App\Subscription\Import\OpmlFeed;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The import of each account, read and written in SQL by the DID of its account.
 *
 * @extends ServiceEntityRepository<OpmlImport>
 */
final class OpmlImportRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly OpmlReviewRepository $lines,
        private readonly OpmlImportFolderRepository $folders,
    ) {
        parent::__construct($registry, OpmlImport::class);
    }

    public function stateOf(Did $did): ?ImportState
    {
        $state = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne(
                <<<'SQL'
                    SELECT opml_import.state FROM opml_import
                    JOIN account ON account.account_id = opml_import.account_id
                    WHERE account.did = :did
                    SQL,
                ['did' => $did->value],
            );

        return \is_string($state) ? ImportState::tryFrom($state) : null;
    }

    public function invalidLinesOf(Did $did): int
    {
        return (int) $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne(
                <<<'SQL'
                    SELECT opml_import.invalid_lines FROM opml_import
                    JOIN account ON account.account_id = opml_import.account_id
                    WHERE account.did = :did
                    SQL,
                ['did' => $did->value],
            );
    }

    /**
     * Replaces the import of the account by the review of these feeds, in one transaction. The caller checks that no
     * import of the account is running: its lines still wait to be written.
     *
     * @param non-empty-list<OpmlFeed> $feeds  the feeds of the review
     * @param list<OpmlFeed>           $listed all the feeds of the file, whose folders the import keeps
     */
    public function review(Did $did, array $feeds, int $invalid, \DateTimeImmutable $now, array $listed = []): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $connection->transactional(function () use ($connection, $did, $feeds, $invalid, $now, $listed): void {
            $this->remove($did);
            $connection->executeStatement(<<<'SQL'
                INSERT INTO opml_import (
                    account_id, state, created_at, invalid_lines, followed_public, followed_private, kept_locally,
                    already_followed, failing_keys
                )
                SELECT account_id, :state, :now, :invalid, 0, 0, 0, 0, '[]' FROM account WHERE did = :did
                SQL, [
                'state' => ImportState::Review->value,
                'now' => $now,
                'invalid' => $invalid,
                'did' => $did->value,
            ], ['now' => Types::DATETIME_IMMUTABLE, 'invalid' => Types::INTEGER]);
            $import = (int) $connection->lastInsertId();
            $this->lines->addReview($import, $feeds);
            $this->folders->keep($import, $listed);
        });
    }

    /**
     * Replaces the import of the account by an import done, with only the folders of these feeds, which the account
     * follows already.
     *
     * @param list<OpmlFeed> $listed
     */
    public function foldersOnly(Did $did, array $listed, \DateTimeImmutable $now): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $connection->transactional(function () use ($connection, $did, $listed, $now): void {
            $this->remove($did);
            $connection->executeStatement(<<<'SQL'
                INSERT INTO opml_import (
                    account_id, state, created_at, invalid_lines, followed_public, followed_private, kept_locally,
                    already_followed, failing_keys
                )
                SELECT account_id, :state, :now, 0, 0, 0, 0, 0, '[]' FROM account WHERE did = :did
                SQL, [
                'state' => ImportState::Done->value,
                'now' => $now,
                'did' => $did->value,
            ], ['now' => Types::DATETIME_IMMUTABLE]);
            $this->folders->keep((int) $connection->lastInsertId(), $listed);
        });
    }

    /**
     * Starts the import that the account reviewed: the ignored lines leave, the others wait for the worker, and the
     * first of them, in the order of the file, go to it.
     *
     * @return list<int> the lines that go to the worker, or none when the account has no import under review
     */
    public function start(Did $did, \DateTimeImmutable $now, int $first): array
    {
        $connection = $this->getEntityManager()->getConnection();

        return $connection->transactional(static function () use ($connection, $did, $now, $first): array {
            $import = $connection->fetchOne(<<<'SQL'
                UPDATE opml_import SET state = :running, created_at = :now
                WHERE state = :review AND account_id = (SELECT account_id FROM account WHERE did = :did)
                RETURNING opml_import_id
                SQL, [
                'running' => ImportState::Running->value,
                'now' => $now,
                'review' => ImportState::Review->value,
                'did' => $did->value,
            ], ['now' => Types::DATETIME_IMMUTABLE]);
            if (false === $import) {
                return [];
            }

            $connection->executeStatement('DELETE FROM opml_import_line WHERE opml_import_id = :import AND choice = :ignore', [
                'import' => $import,
                'ignore' => ImportChoice::Ignore->value,
            ]);

            $connection->executeStatement('UPDATE opml_import_line SET state = :pending WHERE opml_import_id = :import', [
                'pending' => ImportLineState::Pending->value,
                'import' => $import,
            ]);

            return array_map(intval(...), $connection->fetchFirstColumn(<<<'SQL'
                UPDATE opml_import_line SET requested_at = :now
                WHERE opml_import_line_id IN (
                    SELECT opml_import_line_id FROM opml_import_line WHERE opml_import_id = :import
                    ORDER BY position LIMIT :first
                )
                RETURNING opml_import_line_id
                SQL, [
                'now' => $now,
                'import' => $import,
                'first' => $first,
            ], ['now' => Types::DATETIME_IMMUTABLE, 'first' => Types::INTEGER]));
        });
    }

    /**
     * Removes the reviews created before this date, which their account did not validate, with their lines and their
     * folders.
     */
    public function removeReviewsBefore(\DateTimeImmutable $before): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $abandoned = 'SELECT opml_import_id FROM opml_import WHERE state = :review AND created_at < :before';
        $parameters = ['review' => ImportState::Review->value, 'before' => $before];
        $types = ['before' => Types::DATETIME_IMMUTABLE];

        $connection->transactional(function () use ($connection, $abandoned, $parameters, $types): void {
            $this->folders->removeOf($abandoned, $parameters, $types);
            $connection->executeStatement(
                "DELETE FROM opml_import_line WHERE opml_import_id IN ({$abandoned})",
                $parameters,
                $types,
            );
            $connection->executeStatement(
                "DELETE FROM opml_import WHERE opml_import_id IN ({$abandoned})",
                $parameters,
                $types,
            );
        });
    }

    /**
     * Removes the import of the account, its lines and its folders. SQLite does not enforce the foreign keys here: the
     * lines and the folders go first, explicitly.
     */
    private function remove(Did $did): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $import = 'SELECT opml_import_id FROM opml_import WHERE account_id = (SELECT account_id FROM account WHERE did = :did)';

        $this->folders->removeOf($import, ['did' => $did->value]);
        $connection->executeStatement("DELETE FROM opml_import_line WHERE opml_import_id IN ({$import})", [
            'did' => $did->value,
        ]);
        $connection->executeStatement("DELETE FROM opml_import WHERE opml_import_id IN ({$import})", [
            'did' => $did->value,
        ]);
    }
}
