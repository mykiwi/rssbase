<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\OpmlImport;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The import of each account, read and written in SQL by the DID of its account.
 *
 * @extends ServiceEntityRepository<OpmlImport>
 */
final class OpmlImportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OpmlImport::class);
    }
}
