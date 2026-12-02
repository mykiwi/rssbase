<?php

declare(strict_types=1);

namespace App\Repository;

use App\AtProto\Identity\Did;
use App\Entity\UnreadArticle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<UnreadArticle>
 */
final class UnreadArticleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UnreadArticle::class);
    }

    /**
     * The new articles of a feed become unread for every account whose index follows the feed. An account absent for
     * 30 days has no index: it gets the most recent articles when it comes back (addRecentOf).
     *
     * @param list<Uuid> $ids
     */
    public function addArrivals(array $ids): void
    {
        if ([] === $ids) {
            return;
        }

        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                INSERT INTO unread_article (account_id, article_id, feed_id, published_at)
                SELECT account_feed.account_id, article.article_id, article.feed_id, article.published_at
                FROM article JOIN account_feed ON account_feed.feed_id = article.feed_id
                WHERE article.article_id IN (:ids)
                ON CONFLICT (account_id, article_id) DO NOTHING
                SQL, ['ids' => array_map(
                static fn(Uuid $id): string => $id->toBinary(),
                $ids,
            )], ['ids' => ArrayParameterType::BINARY]);
    }

    /**
     * The feeds just entered the index of the account: their most recent articles become unread, as many as the last
     * reading of each feed found, as the feed still publishes them. The articles that the account read stay read, and
     * the older ones are neither: they came before the subscription.
     *
     * @param list<string> $feedKeys
     */
    public function addRecentOf(Did $did, array $feedKeys): void
    {
        if ([] === $feedKeys) {
            return;
        }

        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                WITH recent AS (
                    SELECT article.article_id, article.feed_id, article.published_at, feed.entry_count,
                        ROW_NUMBER() OVER (
                            PARTITION BY article.feed_id ORDER BY article.published_at DESC, article.article_id DESC
                        ) AS position
                    FROM feed JOIN article ON article.feed_id = feed.feed_id
                    WHERE feed.record_key IN (:keys)
                )
                INSERT INTO unread_article (account_id, article_id, feed_id, published_at)
                SELECT account.account_id, recent.article_id, recent.feed_id, recent.published_at
                FROM recent, account
                WHERE account.did = :did AND recent.position <= recent.entry_count AND NOT EXISTS (
                    SELECT 1 FROM read_article
                    WHERE read_article.account_id = account.account_id AND read_article.article_id = recent.article_id
                )
                ON CONFLICT (account_id, article_id) DO NOTHING
                SQL, ['keys' => $feedKeys, 'did' => $did->value], ['keys' => ArrayParameterType::STRING]);
    }
}
