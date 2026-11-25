<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Feed\FeedAddress;
use App\Repository\AccountRepository;
use App\Subscription\FollowedFeeds;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeHub;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class FollowedFeedsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use GetsServices;
    use ResetsTheReading;

    private Connection $connection;

    private ClockInterface $clock;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->clock = self::mockTime(new \DateTimeImmutable('2026-11-25 12:00:00'));
        $this->connection = self::service(Connection::class);
        self::resetTheReading();
        self::service(AccountRepository::class)
            ->recordLogin(self::alice(), Handle::fromString(FakeAtProtoNetwork::ALICE));
        $this->connection->executeStatement('UPDATE account SET last_seen_at = NULL WHERE did = ?', [
            FakeAtProtoNetwork::ALICE_DID,
        ]);
    }

    public function testTheIndexFollowsTheSubscriptionsOfTheRepository(): void
    {
        self::subscribe('https://a.fake.test/feed.xml', title: 'A');
        self::subscribe('https://b.fake.test/feed.xml', title: null);
        $this->followed();

        FakeRepository::reset();
        self::subscribe('https://b.fake.test/feed.xml', title: 'B, renamed');
        $this->clock->sleep(60);
        $subscriptions = $this->followed();

        static::assertCount(1, $subscriptions ?? []);
        static::assertSame(
            [['https://b.fake.test/feed.xml', 'B, renamed']],
            $this->connection->fetchAllNumeric(
                'SELECT feed.url, account_feed.title FROM account_feed JOIN feed ON feed.feed_id = account_feed.feed_id',
            ),
        );
        // RssBase keeps the feed that the account left: another reader may follow it, and its articles stay.
        static::assertSame(2, $this->connection->fetchOne('SELECT COUNT(*) FROM feed'));
    }

    public function testAFeedNeverReadIsReadAtOnceAndTheAccountHearsIt(): void
    {
        FakeWeb::feed('https://a.fake.test/feed.xml', title: 'A', items: [['guid' => '1', 'title' => 'First']]);
        self::subscribe('https://a.fake.test/feed.xml', title: 'A');

        $this->followed();

        static::assertSame(1, $this->connection->fetchOne('SELECT COUNT(*) FROM article'));
        static::assertCount(1, FakeHub::updates());
    }

    public function testAFeedReadRecentlyIsNotReadAgainButALateOneIs(): void
    {
        FakeWeb::feed('https://a.fake.test/feed.xml', title: 'A', items: [['guid' => '1', 'title' => 'First']]);
        self::subscribe('https://a.fake.test/feed.xml', title: 'A');
        $this->followed();

        $this->clock->sleep(3600);
        $this->followed();
        $readings = \count(array_keys(
            FakeAtProtoNetwork::requests(),
            'GET https://a.fake.test/feed.xml',
            strict: true,
        ));
        $this->clock->sleep(3601);
        $this->followed();

        static::assertSame(1, $readings);
        static::assertCount(2, array_keys(
            FakeAtProtoNetwork::requests(),
            'GET https://a.fake.test/feed.xml',
            strict: true,
        ));
    }

    public function testTheVisitIsRecordedOnceAnHourAtMost(): void
    {
        $lastSeenAt = fn(): mixed => $this->connection->fetchOne('SELECT last_seen_at FROM account WHERE did = ?', [
            FakeAtProtoNetwork::ALICE_DID,
        ]);
        $this->followed();
        $this->clock->sleep(3599);
        $this->followed();
        static::assertSame('2026-11-25 12:00:00', $lastSeenAt());

        $this->clock->sleep(1);
        $this->followed();
        static::assertSame('2026-11-25 13:00:00', $lastSeenAt());
    }

    public function testThePdsThatDoesNotAnswerLeavesTheIndexAsItWas(): void
    {
        self::subscribe('https://a.fake.test/feed.xml', title: 'A');
        $this->followed();
        FakeAtProtoNetwork::makeUnreachable('pds.fake.test');

        static::assertNull($this->followed());
        static::assertSame(1, $this->connection->fetchOne('SELECT COUNT(*) FROM account_feed'));
    }

    public function testTheAccountWaitsForTheReadingsOfTheFeedsThatWereDueWhenItAsked(): void
    {
        FakeWeb::feed('https://a.fake.test/feed.xml', title: 'A', items: [['guid' => '1', 'title' => 'First']]);
        self::subscribe('https://a.fake.test/feed.xml', title: 'A');
        $this->followed();
        $this->clock->sleep(600);
        $askedAt = $this->clock->now();

        static::assertTrue(self::service(FollowedFeeds::class)->waitsForReadings(self::alice(), $askedAt));

        self::service(FollowedFeeds::class)->refresh(self::alice());

        static::assertFalse(self::service(FollowedFeeds::class)->waitsForReadings(self::alice(), $askedAt));
    }

    /**
     * @return ?list<Subscription>
     */
    private function followed(): ?array
    {
        return self::service(FollowedFeeds::class)->of(self::alice());
    }

    private static function subscribe(string $feed, ?string $title): void
    {
        $address = FeedAddress::tryFrom($feed) ?? throw new \LogicException();
        FakeRepository::put(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            $address->recordKey(),
            array_filter([
                'feedUrl' => $address->value,
                'title' => $title,
                'createdAt' => '2026-11-24T10:00:00.000Z',
            ]),
        );
    }

    private static function alice(): Did
    {
        return Did::fromString(FakeAtProtoNetwork::ALICE_DID);
    }
}
