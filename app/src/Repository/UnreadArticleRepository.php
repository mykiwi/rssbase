<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\ArticleLine;
use App\Article\ArticlePage;
use App\Article\ListCursor;
use App\AtProto\Identity\Did;
use App\Entity\UnreadArticle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<UnreadArticle>
 */
final class UnreadArticleRepository extends ServiceEntityRepository
{
    use ReadsArticleLines;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UnreadArticle::class);
    }

    /**
     * A page of the unread articles of the account (ReadsArticleLines). The rows of a feed that the account left stay,
     * out of the list.
     *
     * @param ?int    $shownUpTo the last article that the list holds (ArrivedArticles), null for all
     * @param ?string $category  the folded name of the category whose feeds the list keeps, null for all
     *
     * @return list<ArticleLine>
     */
    // The bounds of a page, as every list takes them, then the last article that the list holds and its category.
    // @mago-expect lint:excessive-parameter-list
    public function findLines(
        Did $did,
        ?ListCursor $before,
        ?ListCursor $after,
        int $limit = ArticlePage::SIZE + 1,
        ?int $shownUpTo = null,
        ?string $category = null,
    ): array {
        $shelves = self::SHELVES;
        $target = self::target();
        $followed = self::followedFeed('unread_article.feed_id');
        [$arrived, $arrival] = self::shownUpTo($shownUpTo);
        [$inCategory, $categoryParameter] = null === $category
            ? ['', []]
            : [
                <<<'SQL'
                    AND EXISTS (
                        SELECT 1 FROM account_feed_category
                        WHERE account_feed_category.account_id = account.account_id
                            AND account_feed_category.feed_id = account_feed.feed_id
                            AND account_feed_category.folded = :category
                    )
                    SQL,
                ['category' => $category],
            ];

        return $this->pageOf('unread_article', static fn(string $place, string $order): string => <<<SQL
            SELECT article.article_id, article.title, article.url, {$target}, article.published_at,
                article.reading_minutes, feed.record_key,
                COALESCE(account_feed.title, feed.title, feed.url) AS feed_title, feed.icon_url,
                COALESCE(feed.site_url, feed.url) AS feed_site,
                'unread' AS state, {$shelves}
            FROM account
            JOIN unread_article ON unread_article.account_id = account.account_id
            JOIN account_feed ON account_feed.account_id = account.account_id AND account_feed.feed_id = {$followed}
            JOIN article ON article.article_id = unread_article.article_id
            JOIN feed ON feed.feed_id = account_feed.feed_id
            WHERE account.did = :did {$place} {$arrived} {$inCategory}
            {$order} LIMIT {$limit}
            SQL, ['did' => $did->value, ...$arrival, ...$categoryParameter], $before, $after);
    }

    /**
     * The unread articles of the account in the feeds that it follows, counted up to the cap: the count stops there.
     */
    public function countOf(Did $did, int $cap): int
    {
        $followed = self::followedFeed('unread_article.feed_id');

        return (int) $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne(<<<SQL
                SELECT COUNT(*) FROM (
                    SELECT 1 FROM account
                    JOIN unread_article ON unread_article.account_id = account.account_id
                    JOIN account_feed ON account_feed.account_id = account.account_id
                        AND account_feed.feed_id = {$followed}
                    WHERE account.did = :did
                    LIMIT :cap
                )
                SQL, ['did' => $did->value, 'cap' => $cap], ['cap' => ParameterType::INTEGER]);
    }

    /**
     * One count per feed of the index, through its range of the index of the unread articles, with those of its old
     * addresses: 4 ms for 100,000 unread articles, where a GROUP BY of the rows took 160 ms.
     *
     * @return array<string, int> the unread articles of each feed that the account follows, by the key of the feed
     */
    public function countByFeed(Did $did): array
    {
        /** @var array<string, int> */
        return $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllKeyValue(
                <<<'SQL'
                    SELECT feed.record_key, (
                        SELECT COUNT(*) FROM unread_article
                        WHERE unread_article.account_id = account.account_id
                            AND unread_article.feed_id = account_feed.feed_id
                    ) + (
                        SELECT COUNT(*) FROM moved_feed
                        JOIN unread_article ON unread_article.account_id = moved_feed.account_id
                            AND unread_article.feed_id = moved_feed.from_feed_id
                        WHERE moved_feed.account_id = account.account_id
                            AND moved_feed.to_feed_id = account_feed.feed_id
                    )
                    FROM account
                    JOIN account_feed ON account_feed.account_id = account.account_id
                    JOIN feed ON feed.feed_id = account_feed.feed_id
                    WHERE account.did = :did
                    SQL,
                ['did' => $did->value],
            );
    }

    /**
     * The new articles of a feed become unread for every account whose index follows the feed, but an account that
     * imported the feed before any reading of it succeeded (AccountFeed::skipsBacklog()). An account absent for 30 days
     * has no index: it gets the most recent articles when it comes back (addRecentOf).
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
                WHERE article.article_id IN (:ids) AND account_feed.skips_backlog = 0
                ON CONFLICT (account_id, article_id) DO NOTHING
                SQL, ['ids' => self::binary($ids)], ['ids' => ArrayParameterType::BINARY]);
    }

    /**
     * The read articles of the account among these become unread again.
     *
     * @param list<Uuid> $ids
     *
     * @return list<Uuid> the articles that became unread
     */
    public function addRead(Did $did, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $moved = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchFirstColumn(<<<'SQL'
                INSERT INTO unread_article (account_id, article_id, feed_id, published_at)
                SELECT read_article.account_id, read_article.article_id, read_article.feed_id,
                    read_article.published_at
                FROM account JOIN read_article ON read_article.account_id = account.account_id
                WHERE account.did = :did AND read_article.article_id IN (:ids)
                ON CONFLICT (account_id, article_id) DO NOTHING
                RETURNING article_id
                SQL, ['did' => $did->value, 'ids' => self::binary($ids)], ['ids' => ArrayParameterType::BINARY]);

        return array_map(static fn(mixed $id): Uuid => Uuid::fromBinary(\is_string($id) ? $id : ''), $moved);
    }

    /**
     * @param list<Uuid> $ids
     */
    public function remove(Did $did, array $ids): void
    {
        if ([] === $ids) {
            return;
        }

        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                DELETE FROM unread_article
                WHERE account_id = (SELECT account_id FROM account WHERE did = :did) AND article_id IN (:ids)
                SQL, ['did' => $did->value, 'ids' => self::binary($ids)], ['ids' => ArrayParameterType::BINARY]);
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

    /**
     * @param list<Uuid> $ids
     *
     * @return list<string>
     */
    private static function binary(array $ids): array
    {
        return array_map(static fn(Uuid $id): string => $id->toBinary(), $ids);
    }
}
