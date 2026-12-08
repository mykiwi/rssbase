<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ArticleAnalysis;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ParameterType;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ArticleAnalysis>
 */
final class ArticleAnalysisRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ArticleAnalysis::class);
    }

    /**
     * Turns on or off the analysis of the new articles of a feed by a language model.
     *
     * @return bool false when RssBase does not know the feed
     */
    public function turnAnalysis(string $recordKey, bool $on): bool
    {
        $known = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne(
                'UPDATE feed SET analysis_enabled = :on WHERE record_key = :key RETURNING feed_id',
                [
                    'on' => $on,
                    'key' => $recordKey,
                ],
                ['on' => ParameterType::BOOLEAN],
            );

        return false !== $known;
    }
}
