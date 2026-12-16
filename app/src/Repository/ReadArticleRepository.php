<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\ArticlePage;
use App\Article\HistoryCursor;
use App\Article\ReadLine;
use App\AtProto\Identity\Did;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;

/**
 * The history of an account: the articles that it read, one line for all the copies of an article (account_article),
 * the last read first.
 */
final readonly class ReadArticleRepository
{
    use ReadsArticleLines;

    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * A page of the history of the account: the articles of the feeds that it follows, the last read first. Without
     * $after, read before $before; with it, the first read first, read after $after. One more line than a page tells
     * whether another page follows. A limit of one gives the article next to the cursor.
     *
     * @return list<ReadLine>
     */
    public function findLines(
        Did $did,
        ?HistoryCursor $before,
        ?HistoryCursor $after,
        int $limit = ArticlePage::SIZE + 1,
    ): array {
        $newer = null !== $after;
        $cursor = $after ?? $before;
        $direction = $newer ? 'ASC' : 'DESC';
        $place = null === $cursor
            ? ''
            : \sprintf(
                'AND (account_article.read_at, account_article.published_at, account_article.article_id) %s (:read_at, :at, :id)',
                $newer ? '>' : '<',
            );

        $state = self::state('account_article');
        $relayed = self::relayed();
        $followed = self::followedFeed('account_article.feed_id');
        $rows = $this->connection->fetchAllAssociative(
            <<<SQL
                SELECT article.article_id, article.title, article.url, {$relayed}, article.published_at,
                    article.reading_minutes, feed.record_key,
                    COALESCE(account_feed.title, feed.title, feed.url) AS feed_title, feed.icon_url,
                    COALESCE(feed.site_url, feed.url) AS feed_site,
                    {$state}, account_article.other_copies, account_article.read_at
                FROM account
                JOIN account_article ON account_article.account_id = account.account_id
                JOIN account_feed ON account_feed.account_id = account.account_id
                    AND account_feed.feed_id = {$followed}
                JOIN article ON article.article_id = account_article.article_id
                JOIN feed ON feed.feed_id = account_feed.feed_id
                WHERE account.did = :did AND account_article.read_at IS NOT NULL {$place}
                ORDER BY account_article.read_at {$direction}, account_article.published_at {$direction},
                    account_article.article_id {$direction}
                LIMIT {$limit}
                SQL,
            null === $cursor
                ? ['did' => $did->value]
                : [
                    'did' => $did->value,
                    'read_at' => $cursor->readAt,
                    'at' => $cursor->publishedAt,
                    'id' => $cursor->id->toBinary(),
                ],
            [
                'read_at' => Types::DATETIME_IMMUTABLE,
                'at' => Types::DATETIME_IMMUTABLE,
                'id' => ParameterType::BINARY,
            ],
        );

        return array_map(
            static function (array $row): ReadLine {
                $line = self::line($row);
                /** @var array{read_at: string} $row */
                $readAt = new \DateTimeImmutable($row['read_at'], new \DateTimeZone('UTC'));

                return new ReadLine($line, new HistoryCursor($readAt, $line->place->publishedAt, $line->place->id));
            },
            $rows,
        );
    }

    /**
     * The place of the article in the history of the account, at the line of all its copies: null when the account has
     * not read it.
     */
    public function findPlace(Did $did, Uuid $id): ?HistoryCursor
    {
        $key = ArticleCopy::key('article', 'account.account_id', 'account_feed.feed_id');
        $followed = self::followedFeed('article.feed_id');
        $row = $this->connection->fetchAssociative(<<<SQL
            SELECT account_article.read_at, account_article.published_at, account_article.article_id FROM account
            JOIN article ON article.article_id = :id
            JOIN account_feed ON account_feed.account_id = account.account_id AND account_feed.feed_id = {$followed}
            JOIN account_article ON account_article.account_id = account.account_id
                AND account_article.address_key = {$key}
            WHERE account.did = :did AND account_article.read_at IS NOT NULL
            SQL, ['did' => $did->value, 'id' => $id->toBinary()], ['id' => ParameterType::BINARY]);

        /** @var array{read_at: string, published_at: string, article_id: string}|false $row */
        return false === $row
            ? null
            : new HistoryCursor(
                new \DateTimeImmutable($row['read_at'], new \DateTimeZone('UTC')),
                new \DateTimeImmutable($row['published_at'], new \DateTimeZone('UTC')),
                Uuid::fromBinary($row['article_id']),
            );
    }

    private function connection(): Connection
    {
        return $this->connection;
    }
}
