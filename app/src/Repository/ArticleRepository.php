<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\ArticleLine;
use App\Article\ArticlePage;
use App\Article\FeedOfLine;
use App\Article\Full\FullArticle;
use App\Article\Full\FullState;
use App\Article\ListCursor;
use App\Article\ReadableArticle;
use App\AtProto\Identity\Did;
use App\Entity\Article;
use App\Feed\Refresh\EntryRow;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Article>
 */
final class ArticleRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly UnreadArticleRepository $unread,
    ) {
        parent::__construct($registry, Article::class);
    }

    /**
     * The articles of a feed that a reading finds again, with the digest of the content written for each.
     *
     * @param list<string> $identities
     *
     * @return array<string, array{id: Uuid, bodyHash: ?string}> by identity
     */
    public function findKnown(int $feedId, array $identities): array
    {
        if ([] === $identities) {
            return [];
        }

        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                'SELECT identity, article_id, body_hash FROM article WHERE feed_id = :feed AND identity IN (:identities)',
                ['feed' => $feedId, 'identities' => $identities],
                ['identities' => ArrayParameterType::BINARY],
            );

        $known = [];
        foreach ($rows as $row) {
            /** @var array{identity: string, article_id: string, body_hash: ?string} $row */
            $known[$row['identity']] = ['id' => Uuid::fromBinary($row['article_id']), 'bodyHash' => $row['body_hash']];
        }

        return $known;
    }

    /**
     * Inserts the new articles and updates the others, in one transaction. The date of an article never changes, and
     * a row that did not change is not written. The new articles become unread for the accounts that follow the feed;
     * an article that the feed publishes again keeps its state.
     *
     * @param list<EntryRow> $rows
     * @param list<Uuid>     $arrivals the ids of the rows that are new articles
     */
    public function record(int $feedId, array $rows, array $arrivals): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $connection->transactional(function () use ($connection, $feedId, $rows, $arrivals): void {
            foreach ($rows as $row) {
                $connection->executeStatement(<<<'SQL'
                    INSERT INTO article (
                        article_id, feed_id, identity, url, title, author, published_at, first_seen_at,
                        reading_minutes, body_hash
                    )
                    VALUES (
                        :id, :feed, :identity, :url, :title, :author, COALESCE(:published, CURRENT_TIMESTAMP),
                        CURRENT_TIMESTAMP, :minutes, :hash
                    )
                    ON CONFLICT (feed_id, identity) DO UPDATE SET
                        url = excluded.url,
                        title = excluded.title,
                        author = excluded.author,
                        reading_minutes = CASE
                            WHEN article.full_state = 'fetched' THEN article.reading_minutes
                            ELSE excluded.reading_minutes
                        END,
                        body_hash = excluded.body_hash
                    WHERE article.url IS NOT excluded.url
                        OR article.title IS NOT excluded.title
                        OR article.author IS NOT excluded.author
                        OR article.body_hash IS NOT excluded.body_hash
                    SQL, [
                    'id' => $row->id->toBinary(),
                    'feed' => $feedId,
                    'identity' => $row->entry->identity,
                    'url' => $row->entry->url,
                    'title' => $row->title,
                    'author' => $row->entry->author,
                    'published' => $row->publishedAt,
                    'minutes' => $row->readingMinutes,
                    'hash' => $row->bodyHash,
                ], [
                    'id' => ParameterType::BINARY,
                    'identity' => ParameterType::BINARY,
                    'published' => Types::DATETIME_IMMUTABLE,
                    'hash' => ParameterType::BINARY,
                ]);
            }

            $this->unread->addArrivals($arrivals);
        });
    }

    /**
     * A page of the articles of the feeds that the account follows, or of one of them. Without $after, the most
     * recent first, older than $before; with it, the oldest first, newer than $after. One more line than a page tells
     * whether another page follows. A limit of one gives the article next to the cursor.
     *
     * The list of all the feeds takes the first lines of each feed, through its index, then merges them: the sort
     * stays as small as a page per feed, whatever the number of articles of the feeds.
     *
     * @return list<ArticleLine>
     */
    public function findLines(
        Did $did,
        ?string $feedKey,
        ?ListCursor $before,
        ?ListCursor $after,
        int $limit = ArticlePage::SIZE + 1,
    ): array {
        $newer = null !== $after;
        $cursor = $after ?? $before;
        $order = $newer ? 'ASC' : 'DESC';
        $place = null === $cursor
            ? ''
            : \sprintf('AND (top.published_at, top.article_id) %s (:at, :id)', $newer ? '>' : '<');
        $feed = null === $feedKey ? '' : 'AND feed.record_key = :feed';

        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<SQL
                    SELECT article.article_id, article.title, article.url, article.published_at, article.reading_minutes,
                        feed.record_key, COALESCE(account_feed.title, feed.title, feed.url) AS feed_title, feed.icon_url
                    FROM account
                    JOIN account_feed ON account_feed.account_id = account.account_id
                    JOIN feed ON feed.feed_id = account_feed.feed_id
                    JOIN article ON article.rowid IN (
                        SELECT top.rowid FROM article AS top
                        WHERE top.feed_id = account_feed.feed_id {$place}
                        ORDER BY top.published_at {$order}, top.article_id {$order}
                        LIMIT {$limit}
                    )
                    WHERE account.did = :did {$feed}
                    ORDER BY article.published_at {$order}, article.article_id {$order}
                    LIMIT {$limit}
                    SQL,
                array_filter(
                    [
                        'did' => $did->value,
                        'feed' => $feedKey,
                        'at' => $cursor?->publishedAt,
                        'id' => $cursor?->id->toBinary(),
                    ],
                    static fn(mixed $value): bool => null !== $value,
                ),
                ['at' => Types::DATETIME_IMMUTABLE, 'id' => ParameterType::BINARY],
            );

        return array_map(self::line(...), $rows);
    }

    /**
     * The article, when it belongs to a feed that the account follows.
     */
    public function findReadable(Did $did, Uuid $id): ?ReadableArticle
    {
        $row = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAssociative(<<<'SQL'
                SELECT article.article_id, article.title, article.url, article.published_at, article.reading_minutes,
                    article.author, article.full_state, article.full_requested_at, feed.record_key,
                    COALESCE(account_feed.title, feed.title, feed.url) AS feed_title, feed.icon_url, feed.site_url
                FROM article
                JOIN feed ON feed.feed_id = article.feed_id
                JOIN account_feed ON account_feed.feed_id = article.feed_id
                JOIN account ON account.account_id = account_feed.account_id
                WHERE article.article_id = :id AND account.did = :did
                SQL, ['id' => $id->toBinary(), 'did' => $did->value], ['id' => ParameterType::BINARY]);

        if (false === $row) {
            return null;
        }

        /** @var array{author: ?string, site_url: ?string, full_state: ?string, full_requested_at: ?string} $row */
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

    /**
     * @param array<string, mixed> $row
     */
    private static function line(array $row): ArticleLine
    {
        /** @var array{article_id: string, title: string, url: ?string, published_at: string, reading_minutes: ?int, record_key: string, feed_title: string, icon_url: ?string} $row */
        return new ArticleLine(
            new ListCursor(
                new \DateTimeImmutable($row['published_at'], new \DateTimeZone('UTC')),
                Uuid::fromBinary($row['article_id']),
            ),
            $row['title'],
            $row['url'],
            $row['reading_minutes'],
            new FeedOfLine($row['record_key'], $row['feed_title'], $row['icon_url']),
        );
    }
}
