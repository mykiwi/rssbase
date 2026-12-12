<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Article\ArticleAddress;
use App\AtProto\Identity\Did;
use App\Feed\FeedAddress;
use App\Feed\Statistics\StatisticsRebuild;
use App\Repository\AccountFeedRepository;
use App\Repository\ArticleCopies;
use App\Repository\FeedRepository;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Feeds and their articles written straight in the database, as readings would have left them.
 *
 * @require-extends KernelTestCase
 */
trait AddsArticles
{
    /**
     * The account follows these feeds in its index, as its last visit left it.
     *
     * @param array<string, ?string> $feeds the title of the subscription of each feed, by address
     */
    private static function followInTheIndex(string $did, array $feeds): void
    {
        $now = new \DateTimeImmutable();
        $index = self::getContainer()->get(AccountFeedRepository::class);
        static::assertInstanceOf(AccountFeedRepository::class, $index);
        $subscriptions = [];
        foreach ($feeds as $feed => $title) {
            $address = self::feedAddress($feed);
            $subscriptions[] = new Subscription(
                $address,
                $title,
                null,
                $now,
                Copies::one(Place::Repository, $address->recordKey()),
            );
        }

        $index->follow(Did::fromString($did), $subscriptions, [Place::Repository], $now);
    }

    /**
     * Articles of a feed, one an hour from $from on, the oldest first. A feed that no account follows is added. As
     * after a reading, they become unread for the accounts that follow the feed, the feed still publishes all its
     * articles, so that an account that subscribes later finds them unread, and its statistics count them.
     *
     * @return list<Uuid> their ids, the oldest first
     */
    private static function addArticles(string $feed, int $count, string $from, string $prefix = 'Article'): array
    {
        $feeds = self::getContainer()->get(FeedRepository::class);
        static::assertInstanceOf(FeedRepository::class, $feeds);
        $feeds->addMissing([self::feedAddress($feed)], new \DateTimeImmutable());
        $connection = self::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $feedId = $connection->fetchOne('SELECT feed_id FROM feed WHERE url = ?', [self::feedAddress($feed)->value]);

        $ids = [];
        for ($index = 0; $index < $count; ++$index) {
            $id = Uuid::v7();
            $at = new \DateTimeImmutable($from)
                ->modify("+{$index} hours")
                ->format('Y-m-d H:i:s');
            $url = "{$feed}/{$id->toRfc4122()}";
            $connection->executeStatement(<<<'SQL'
                INSERT INTO article (
                    article_id, feed_id, identity, url, address_key, title, published_at, first_seen_at, reading_minutes
                )
                VALUES (:id, :feed, :identity, :url, :key, :title, :at, :at, 2)
                SQL, [
                'id' => $id->toBinary(),
                'feed' => $feedId,
                'identity' => random_bytes(32),
                'url' => $url,
                'key' => ArticleAddress::ofEntry($url, $id),
                'title' => "{$prefix} {$index}",
                'at' => $at,
            ], [
                'id' => ParameterType::BINARY,
                'identity' => ParameterType::BINARY,
                'key' => ParameterType::BINARY,
            ]);
            $ids[] = $id;
        }

        $connection->executeStatement('UPDATE feed SET entry_count = (SELECT count(*) FROM article WHERE feed_id = :feed) WHERE feed_id = :feed', [
            'feed' => $feedId,
        ]);
        StatisticsRebuild::run($connection, (int) $feedId);
        $copies = self::getContainer()->get(ArticleCopies::class);
        static::assertInstanceOf(ArticleCopies::class, $copies);
        $copies->addArrivals($ids);

        return $ids;
    }

    private static function feedAddress(string $feed): FeedAddress
    {
        return FeedAddress::tryFrom($feed) ?? throw new \LogicException("{$feed} is no address.");
    }
}
