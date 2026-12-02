<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\UnreadArticle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UnreadArticle>
 */
final class UnreadArticleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UnreadArticle::class);
    }
}
