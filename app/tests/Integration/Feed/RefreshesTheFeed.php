<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\Article\ArticleBodies;
use App\AtProto\Identity\Did;
use App\Feed\FeedAddress;
use App\Feed\Refresh\RefreshFeed;
use App\Feed\Refresh\RefreshFeedHandler;
use App\Repository\FeedRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;

/**
 * One feed known to RssBase, read by the handler of the worker, at a time that the test moves.
 *
 * @require-extends KernelTestCase
 */
trait RefreshesTheFeed
{
    use ClockSensitiveTrait;
    use ResetsTheReading;

    private const string FEED = 'https://blog.fake.test/feed.xml';

    private Connection $connection;

    private ClockInterface $clock;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->clock = self::mockTime(new \DateTimeImmutable('2026-11-25 12:00:00'));
        $this->connection = self::service(Connection::class);
        self::resetTheReading($this->connection, self::articlesDirectory());
        self::service(FeedRepository::class)->addMissing([self::address()], $this->clock->now());
    }

    private function refresh(?Did $announceTo = null): void
    {
        self::service(RefreshFeedHandler::class)(new RefreshFeed(self::address()->recordKey(), $announceTo));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function articles(): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT * FROM article ORDER BY published_at DESC, article_id DESC',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function feed(): array
    {
        $feed = $this->connection->fetchAssociative('SELECT * FROM feed');

        return false === $feed ? throw new \LogicException('No feed.') : $feed;
    }

    /**
     * @return array{mixed, mixed, mixed}
     */
    private function failureState(): array
    {
        $feed = $this->feed();

        return [$feed['failure'], $feed['failures'], $feed['next_fetch_at']];
    }

    /**
     * @param array<string, mixed> $article
     */
    private static function contentOf(array $article): ?string
    {
        return self::service(ArticleBodies::class)
            ->read(self::address()->recordKey(), Uuid::fromBinary((string) $article['article_id']))
            ->content;
    }

    private static function address(): FeedAddress
    {
        return FeedAddress::tryFrom(self::FEED) ?? throw new \LogicException();
    }

    private static function articlesDirectory(): string
    {
        $root = self::getContainer()->getParameter('kernel.project_dir');

        return (\is_string($root) ? $root : throw new \LogicException()) . '/var/articles_test';
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(string $class): object
    {
        $service = self::getContainer()->get($class);

        return $service instanceof $class ? $service : throw new \LogicException("No service {$class}.");
    }
}
