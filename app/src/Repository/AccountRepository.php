<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Entity\Account;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Account>
 */
final class AccountRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Account::class);
    }

    /**
     * The trace survives sign-out: an account that signed in once stays known.
     */
    public function hasSignedIn(Did $did): bool
    {
        return false !== $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne('SELECT 1 FROM account WHERE did = ? LIMIT 1', [$did->value]);
    }

    /**
     * Inserts the account or updates its handle and its date, in one statement dated by the database:
     * no read first, and two logins at the same time cannot create two rows.
     */
    public function recordLogin(Did $did, Handle $handle): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(
                <<<'SQL'
                    INSERT INTO account (did, handle, last_login_at) VALUES (:did, :handle, CURRENT_TIMESTAMP)
                    ON CONFLICT (did) DO UPDATE SET handle = excluded.handle, last_login_at = excluded.last_login_at
                    SQL,
                ['did' => $did->value, 'handle' => $handle->value],
            );
    }

    /**
     * Counts the accounts that signed in once, those seen in the last hour, as recordVisit writes the date of a visit
     * once an hour at most, and those seen since $readerSince, whose feeds RssBase reads. The count scans the accounts.
     *
     * @return array{signedIn: int, seenLastHour: int, readers: int}
     */
    public function countSignedInAndSeen(\DateTimeImmutable $now, \DateTimeImmutable $readerSince): array
    {
        /** @var array{signedIn: int, seenLastHour: int, readers: int} */
        return $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAssociative(<<<'SQL'
                SELECT COUNT(*) AS "signedIn",
                    COUNT(CASE WHEN last_seen_at >= :hour_ago THEN 1 END) AS "seenLastHour",
                    COUNT(CASE WHEN last_seen_at >= :reader_since THEN 1 END) AS readers
                FROM account
                SQL, [
                'hour_ago' => $now->modify('-1 hour'),
                'reader_since' => $readerSince,
            ], ['hour_ago' => Types::DATETIME_IMMUTABLE, 'reader_since' => Types::DATETIME_IMMUTABLE]);
    }

    /**
     * The account opened its articles, a feed or its subscriptions: its feeds are read while it comes back. The date
     * is written once an hour at most.
     */
    public function recordVisit(Did $did, \DateTimeImmutable $now): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                UPDATE account SET last_seen_at = :now
                WHERE did = :did AND (last_seen_at IS NULL OR last_seen_at <= :hour_ago)
                SQL, [
                'now' => $now,
                'did' => $did->value,
                'hour_ago' => $now->modify('-1 hour'),
            ], ['now' => Types::DATETIME_IMMUTABLE, 'hour_ago' => Types::DATETIME_IMMUTABLE]);
    }
}
