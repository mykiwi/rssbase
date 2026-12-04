<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\OpmlImportLine;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The lines of the imports, read and written in SQL in batches: a file may list thousands of feeds.
 *
 * @extends ServiceEntityRepository<OpmlImportLine>
 */
final class OpmlImportLineRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OpmlImportLine::class);
    }
}
