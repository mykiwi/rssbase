<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\ArticleLine;
use App\Article\ArticlePage;
use App\Article\Full\FullArticle;
use App\Article\Full\FullState;
use App\Article\ListCursor;
use App\Article\ReadableArticle;
use App\AtProto\Identity\Did;
use App\Entity\Article;
use App\Feed\Refresh\EntryRow;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Article>
 */
final class ArticleRepository extends ServiceEntityRepository
{
    use ReadsArticleLines;

    public function __construct(
        ManagerRegistry $registry,
        private readonly ArticleCopies $copies,
        private readonly MovedFeedRepository $moves,
        private readonly FeedStatisticsRepository $statistics,
    ) {
        parent::__construct($registry, Article::class);
    }

    /**
     * The articles of a feed that a reading finds again, with their address, the digest of the content written for
     * each, their target (App\Article\ArticleTarget), and the keys and the site that make their copies
     * (App\Article\ArticleAddress).
     *
     * @param list<string> $identities
     *
     * @return array<string, array{id: Uuid, url: ?string, bodyHash: ?string, target: ?string, addressKey: ?string, targetKey: ?string, leavesSite: bool}> by identity
     */
    public function findKnown(int $feedId, array $identities): array
    {
        if ([] === $identities) {
            return [];
        }

        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(<<<'SQL'
                SELECT identity, article_id, url, body_hash, target_url, address_key, target_key, leaves_site FROM article
                WHERE feed_id = :feed AND identity IN (:identities)
                SQL, ['feed' => $feedId, 'identities' => $identities], ['identities' => ArrayParameterType::BINARY]);

        $known = [];
        foreach ($rows as $row) {
            /** @var array{identity: string, article_id: string, url: ?string, body_hash: ?string, target_url: ?string, address_key: ?string, target_key: ?string, leaves_site: int} $row */
            $known[$row['identity']] = [
                'id' => Uuid::fromBinary($row['article_id']),
                'url' => $row['url'],
                'bodyHash' => $row['body_hash'],
                'target' => $row['target_url'],
                'addressKey' => $row['address_key'],
                'targetKey' => $row['target_key'],
                'leavesSite' => 1 === $row['leaves_site'],
            ];
        }

        return $known;
    }

    /**
     * Inserts the new articles and updates the others, in one transaction. The date of an article never changes, and
     * a row that did not change is not written. The new articles reach the accounts that follow the feed
     * (ArticleCopies::addArrivals()); an article that the feed publishes again keeps its state. The feed keeps the number of its entries, and the
     * counters of its statistics follow the new articles and the new addresses. An article whose page changes (its
     * target, else its address) loses the feeds that the old page announced, and waits for the search of the new one.
     *
     * @param list<EntryRow>                                                $rows
     * @param list<Uuid>                                                    $arrivals the ids of the rows that are new
     *                                                                                articles
     * @param array<string, array{id: Uuid, url: ?string, bodyHash: ?string, target: ?string, addressKey: ?string, targetKey: ?string, leavesSite: bool}> $known    the other rows as they were, by
     *                                                                                identity (findKnown)
     */
    public function record(int $feedId, array $rows, array $arrivals, array $known = []): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $connection->transactional(function () use ($connection, $feedId, $rows, $arrivals, $known): void {
            foreach ($rows as $row) {
                $connection->executeStatement(<<<'SQL'
                    INSERT INTO article (
                        article_id, feed_id, identity, url, target_url, address_key, target_key, leaves_site, title,
                        author, published_at, first_seen_at, reading_minutes, body_hash
                    )
                    VALUES (
                        :id, :feed, :identity, :url, :target, :address_key, :target_key, :leaves_site, :title, :author,
                        COALESCE(:published, CURRENT_TIMESTAMP), CURRENT_TIMESTAMP, :minutes, :hash
                    )
                    ON CONFLICT (feed_id, identity) DO UPDATE SET
                        url = excluded.url,
                        target_url = excluded.target_url,
                        address_key = excluded.address_key,
                        target_key = excluded.target_key,
                        leaves_site = excluded.leaves_site,
                        announced_feeds = CASE
                            WHEN COALESCE(excluded.target_url, excluded.url) IS COALESCE(article.target_url, article.url)
                                THEN article.announced_feeds
                        END,
                        title = excluded.title,
                        author = excluded.author,
                        reading_minutes = CASE
                            WHEN article.full_state = 'fetched' THEN article.reading_minutes
                            ELSE excluded.reading_minutes
                        END,
                        body_hash = excluded.body_hash
                    WHERE article.url IS NOT excluded.url
                        OR article.target_url IS NOT excluded.target_url
                        OR article.address_key IS NOT excluded.address_key
                        OR article.target_key IS NOT excluded.target_key
                        OR article.leaves_site IS NOT excluded.leaves_site
                        OR article.title IS NOT excluded.title
                        OR article.author IS NOT excluded.author
                        OR article.body_hash IS NOT excluded.body_hash
                    SQL, [
                    'id' => $row->id->toBinary(),
                    'feed' => $feedId,
                    'identity' => $row->entry->identity,
                    'url' => $row->entry->url,
                    'target' => $row->target,
                    'address_key' => $row->addressKey,
                    'target_key' => $row->targetKey,
                    'leaves_site' => $row->leavesSite,
                    'title' => $row->title,
                    'author' => $row->entry->author,
                    'published' => $row->publishedAt,
                    'minutes' => $row->readingMinutes,
                    'hash' => $row->bodyHash,
                ], [
                    'id' => ParameterType::BINARY,
                    'identity' => ParameterType::BINARY,
                    'address_key' => ParameterType::BINARY,
                    'target_key' => ParameterType::BINARY,
                    'leaves_site' => ParameterType::BOOLEAN,
                    'published' => Types::DATETIME_IMMUTABLE,
                    'hash' => ParameterType::BINARY,
                ]);
            }

            // In the same transaction: a feed that enters an index meanwhile finds both (ArticleCopies::addRecentOf()).
            $connection->executeStatement('UPDATE feed SET entry_count = :count WHERE feed_id = :feed', [
                'count' => \count($rows),
                'feed' => $feedId,
            ]);
            $this->copies->rekeyEntries(array_values(array_filter(array_map(static fn(EntryRow $row): ?array => (
                null === $row->formerKeys ? null : [$row->id, ...$row->formerKeys]
            ), $rows))));
            $this->copies->addArrivals($arrivals);
            $this->statistics->addArrivals($feedId, $arrivals);
            $this->statistics->moveAddresses($feedId, $rows, $known);
            $connection->executeStatement('UPDATE account_feed SET skips_backlog = 0 WHERE feed_id = :feed AND skips_backlog = 1', [
                'feed' => $feedId,
            ]);
        });
    }

    /**
     * A page of the articles of a feed that the account follows, each with its state for the account
     * (ReadsArticleLines).
     *
     * @param ?int $shownUpTo the last article that the list holds (ArrivedArticles), null for all
     *
     * @return list<ArticleLine>
     */
    // The bounds of a page, as every list takes them, then the last article that the list holds.
    // @mago-expect lint:excessive-parameter-list
    public function findLines(
        Did $did,
        string $feedKey,
        ?ListCursor $before,
        ?ListCursor $after,
        int $limit = ArticlePage::SIZE + 1,
        ?int $shownUpTo = null,
    ): array {
        $state = self::state('article_state');
        $stateOfArticle = self::stateOfArticle();
        $relayed = self::relayed();
        [$feeds, $moves] = $this->moves->articlesOfFeedPage($did, $feedKey);
        [$arrived, $arrival] = self::shownUpTo($shownUpTo, 'article.rowid');

        return $this->pageOf('article', static fn(string $place, string $order): string => <<<SQL
            SELECT article.article_id, article.title, article.url, {$relayed}, article.published_at,
                article.reading_minutes, feed.record_key,
                COALESCE(account_feed.title, feed.title, feed.url) AS feed_title, feed.icon_url,
                COALESCE(feed.site_url, feed.url) AS feed_site,
                {$state}
            FROM account
            JOIN account_feed ON account_feed.account_id = account.account_id
            JOIN feed ON feed.feed_id = account_feed.feed_id
            JOIN article ON {$feeds}
            {$stateOfArticle}
            WHERE account.did = :did AND feed.record_key = :feed {$place} {$arrived}
            {$order} LIMIT {$limit}
            SQL, ['did' => $did->value, 'feed' => $feedKey, ...$arrival, ...$moves], $before, $after);
    }

    /**
     * Whether a feed that the account follows has an article: when none is unread, everything is read.
     */
    public function hasArticles(Did $did): bool
    {
        return false !== $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne(
                <<<'SQL'
                    SELECT 1 FROM account
                    JOIN account_feed ON account_feed.account_id = account.account_id
                    JOIN article ON article.feed_id = account_feed.feed_id
                    WHERE account.did = :did
                    UNION ALL
                    SELECT 1 FROM account
                    JOIN account_feed ON account_feed.account_id = account.account_id
                    JOIN moved_feed ON moved_feed.account_id = account.account_id
                        AND moved_feed.to_feed_id = account_feed.feed_id
                    JOIN article ON article.feed_id = moved_feed.from_feed_id
                    WHERE account.did = :did
                    LIMIT 1
                    SQL,
                ['did' => $did->value],
            );
    }

    /**
     * The article, when it belongs to a feed that the account follows.
     */
    public function findReadable(Did $did, Uuid $id): ?ReadableArticle
    {
        $state = self::state('article_state');
        $stateOfArticle = self::stateOfArticle();
        $relayed = self::relayed();
        $followed = self::followedFeed('article.feed_id');
        $row = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAssociative(<<<SQL
                SELECT article.article_id, article.title, article.url, {$relayed}, article.published_at,
                    article.reading_minutes, article.author, article.full_state, article.full_requested_at, feed.record_key,
                    COALESCE(account_feed.title, feed.title, feed.url) AS feed_title, feed.icon_url,
                    COALESCE(feed.site_url, feed.url) AS feed_site, origin.record_key AS content_key,
                    origin.site_url, {$state}
                FROM article
                JOIN account ON account.did = :did
                JOIN account_feed ON account_feed.account_id = account.account_id AND account_feed.feed_id = {$followed}
                JOIN feed ON feed.feed_id = account_feed.feed_id
                JOIN feed AS origin ON origin.feed_id = article.feed_id
                {$stateOfArticle}
                WHERE article.article_id = :id
                SQL, ['id' => $id->toBinary(), 'did' => $did->value], ['id' => ParameterType::BINARY]);

        if (false === $row) {
            return null;
        }

        /** @var array{author: ?string, site_url: ?string, content_key: string, full_state: ?string, full_requested_at: ?string} $row */
        return new ReadableArticle(
            self::line($row),
            $row['author'],
            $row['site_url'],
            new FullArticle(
                null === $row['full_state'] ? null : FullState::tryFrom($row['full_state']),
                null === $row['full_requested_at']
                    ? null
                    : new \DateTimeImmutable($row['full_requested_at'], new \DateTimeZone('UTC')),
            ),
            $row['content_key'],
        );
    }

    /**
     * Asks for the full article, unless it is fetched or a request is under way: the button serves once for all the
     * readers of the feed.
     *
     * @return bool whether this request is the one to fetch it
     */
    public function requestFullText(Uuid $id, \DateTimeImmutable $now): bool
    {
        return 1 === $this->getEntityManager()->getConnection()->executeStatement(<<<'SQL'
            UPDATE article SET full_state = 'requested', full_requested_at = :now
            WHERE article_id = :id AND (
                full_state IS NULL OR full_state = 'failed'
                OR (full_state = 'requested' AND full_requested_at <= :timed_out)
            )
            SQL, [
            'now' => $now,
            'id' => $id->toBinary(),
            'timed_out' => $now->modify(\sprintf('-%d seconds', FullArticle::TIMEOUT)),
        ], ['now' => Types::DATETIME_IMMUTABLE, 'id' => ParameterType::BINARY, 'timed_out' => Types::DATETIME_IMMUTABLE]);
    }

    /**
     * @return ?array{url: ?string, feedKey: string}
     */
    public function findForFullText(Uuid $id): ?array
    {
        $row = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAssociative(
                'SELECT article.url, feed.record_key FROM article JOIN feed ON feed.feed_id = article.feed_id WHERE article_id = :id',
                ['id' => $id->toBinary()],
                ['id' => ParameterType::BINARY],
            );

        /** @var array{url: ?string, record_key: string}|false $row */
        return false === $row ? null : ['url' => $row['url'], 'feedKey' => $row['record_key']];
    }

    /**
     * @param ?int $readingMinutes the reading time of the full text, null to keep the one of the content of the feed
     */
    public function recordFullText(Uuid $id, FullState $state, ?int $readingMinutes): void
    {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                UPDATE article SET full_state = :state, reading_minutes = COALESCE(:minutes, reading_minutes)
                WHERE article_id = :id
                SQL, [
                'state' => $state->value,
                'minutes' => $readingMinutes,
                'id' => $id->toBinary(),
            ], ['id' => ParameterType::BINARY]);
    }

    private function connection(): Connection
    {
        return $this->getEntityManager()->getConnection();
    }
}
