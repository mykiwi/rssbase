<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\Feed\Feed;
use App\Feed\FeedAddress;
use App\Subscription\AddressChange;
use App\Subscription\Categories;
use App\Subscription\Edit;
use App\Subscription\Exception\OldAddressKept;
use App\Subscription\FollowedFeeds;
use App\Subscription\Subscription;
use App\Subscription\Subscriptions;
use App\Subscription\Visibility;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSentryTransport;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A change of address whose writes do not all come back.
 */
final class AddressChangeTest extends KernelTestCase
{
    use ResetsTheReading;
    use SignsInAlice;

    private const string OLD = 'https://letters.fake.test/feed.xml';
    private const string NEW = 'https://newsletter.fake.test/rss';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetTheReading();
        self::signInAlice();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::OLD), [
            'feedUrl' => self::OLD,
            'createdAt' => '2026-11-20T10:00:00.000Z',
        ]);
        // The visit that indexes the feed of the old address.
        self::service(FollowedFeeds::class)->of(self::alice());
    }

    public function testAWriteWhoseAnswerIsLostIsReadAgainAndTheMoveGoesOn(): void
    {
        FakeRepository::loseAnswerOf(1);

        $this->move();

        static::assertSame(
            [self::key(self::NEW)],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
        static::assertSame(1, (int) self::service(Connection::class)->fetchOne('SELECT COUNT(*) FROM moved_feed'));
    }

    public function testAnOldRecordThatStaysIsSaidOnceTheNewAddressIsFollowed(): void
    {
        FakeRepository::failWrite(2);

        try {
            $this->move();
            static::fail('The old record was deleted.');
        } catch (OldAddressKept) {
            static::assertCount(2, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
            static::assertSame(1, (int) self::service(Connection::class)->fetchOne('SELECT COUNT(*) FROM moved_feed'));
        }
    }

    public function testAMoveToTheNewAddressThatTheSearchFoundCountsInTheMetrics(): void
    {
        FakeSentryTransport::reset();
        self::service(Connection::class)
            ->executeStatement("UPDATE feed SET failure = 'not_found', suggested_url = ? WHERE url = ?", [
                self::NEW,
                self::OLD,
            ]);

        $this->move();
        \Sentry\traceMetrics()->flush();

        static::assertSame(1, FakeSentryTransport::counter('feed.address_suggestion.used'));
    }

    private function move(): void
    {
        $subscription = self::service(Subscriptions::class)->of(
            self::alice(),
        )->subscriptions[0] ?? throw new \LogicException('Alice follows no feed.');
        $feed = new Feed(FeedAddress::tryFrom(self::NEW) ?? throw new \LogicException(), 'The newsletter', null);

        self::service(AddressChange::class)
            ->move($subscription, $feed, new Edit(null, Categories::none(), Visibility::Public, $feed));
    }

    private static function key(string $feed): string
    {
        return (FeedAddress::tryFrom($feed) ?? throw new \LogicException())->recordKey();
    }
}
