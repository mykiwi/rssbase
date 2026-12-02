<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Feed\FeedAddress;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountRepository;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The index keeps the place of each subscription: a visit removes only the feeds of the places it read.
 */
final class AccountFeedPlacesTest extends KernelTestCase
{
    use GetsServices;
    use ResetsTheReading;

    private const string PUBLIC_FEED = 'https://public.fake.test/feed.xml';
    private const string PRIVATE_FEED = 'https://private.fake.test/feed.xml?token=s3cr3t';

    private Did $alice;
    private AccountFeedRepository $index;

    protected function setUp(): void
    {
        self::resetTheReading();
        $this->alice = Did::fromString(FakeAtProtoNetwork::ALICE_DID);
        self::service(AccountRepository::class)
            ->recordLogin($this->alice, Handle::fromString(FakeAtProtoNetwork::ALICE));
        $this->index = self::service(AccountFeedRepository::class);
    }

    public function testAVisitWithoutTheLibraryKeepsItsFeeds(): void
    {
        $this->visit([Place::Repository, Place::Local, Place::Space], [
            self::subscription(self::PUBLIC_FEED, Place::Repository),
            self::subscription(self::PRIVATE_FEED, Place::Space),
        ]);

        $this->visit([Place::Repository, Place::Local], [self::subscription(self::PUBLIC_FEED, Place::Repository)]);

        static::assertSame([self::PUBLIC_FEED => 'repository', self::PRIVATE_FEED => 'space'], $this->indexed());
    }

    public function testAVisitThatReadsTheLibraryRemovesItsFeedsThatLeft(): void
    {
        $this->visit([Place::Repository, Place::Local, Place::Space], [self::subscription(
            self::PRIVATE_FEED,
            Place::Space,
        )]);

        $this->visit([Place::Repository, Place::Local, Place::Space], []);

        static::assertSame([], $this->indexed());
    }

    public function testAFeedFollowedInPrivateIsMarkedForGood(): void
    {
        $this->visit([Place::Repository, Place::Local, Place::Space], [
            self::subscription(self::PUBLIC_FEED, Place::Repository),
            self::subscription(self::PRIVATE_FEED, Place::Local),
        ]);
        $this->visit([Place::Repository, Place::Local, Place::Space], [
            self::subscription(self::PRIVATE_FEED, Place::Repository),
        ]);

        static::assertSame([self::PRIVATE_FEED => 'repository'], $this->indexed());
        static::assertSame(
            [self::PUBLIC_FEED => 0, self::PRIVATE_FEED => 1],
            self::service(Connection::class)->fetchAllKeyValue('SELECT url, was_private FROM feed ORDER BY url DESC'),
        );
    }

    public function testAVisitThatChangesNothingWritesNothing(): void
    {
        $subscriptions = [
            self::subscription(self::PUBLIC_FEED, Place::Repository),
            self::subscription(self::PRIVATE_FEED, Place::Space),
        ];
        $this->visit([Place::Repository, Place::Local, Place::Space], $subscriptions);
        $connection = self::service(Connection::class);
        $changes = $connection->fetchOne('SELECT total_changes()');

        $this->visit([Place::Repository, Place::Local, Place::Space], $subscriptions);
        $this->visit([Place::Repository, Place::Local], [self::subscription(self::PUBLIC_FEED, Place::Repository)]);

        static::assertSame($changes, $connection->fetchOne('SELECT total_changes()'));
    }

    public function testARefusedLibraryLeavesTheIndex(): void
    {
        $this->visit([Place::Repository, Place::Local, Place::Space], [
            self::subscription(self::PUBLIC_FEED, Place::Repository),
            self::subscription(self::PRIVATE_FEED, Place::Space),
        ]);

        $this->index->forgetPlace($this->alice, Place::Space);

        static::assertSame([self::PUBLIC_FEED => 'repository'], $this->indexed());
    }

    /**
     * @param non-empty-list<Place> $read
     * @param list<Subscription>    $subscriptions
     */
    private function visit(array $read, array $subscriptions): void
    {
        $this->index->follow($this->alice, $subscriptions, $read, new \DateTimeImmutable());
    }

    /**
     * @return array<string, string> the place of each indexed feed, by address
     */
    private function indexed(): array
    {
        /** @var array<string, string> */
        return self::service(Connection::class)->fetchAllKeyValue(<<<'SQL'
            SELECT feed.url, account_feed.place FROM account_feed JOIN feed ON feed.feed_id = account_feed.feed_id
            ORDER BY feed.url DESC
            SQL);
    }

    private static function subscription(string $address, Place $place): Subscription
    {
        $feed = FeedAddress::tryFrom($address) ?? throw new \LogicException();

        return new Subscription(
            $feed,
            null,
            null,
            new \DateTimeImmutable('2026-11-20'),
            Copies::one($place, $feed->recordKey()),
        );
    }
}
