<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\Feed\Feed;
use App\Feed\FeedAddress;
use App\Subscription\Categories;
use App\Subscription\Edit;
use App\Subscription\Exception\OldAddressKept;
use App\Subscription\FollowedFeeds;
use App\Subscription\Subscription;
use App\Subscription\SubscriptionMerge;
use App\Subscription\Subscriptions;
use App\Subscription\Visibility;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSentryTransport;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A merge into the subscription that the account has at the new address, whose writes do not all come back.
 */
final class SubscriptionMergeTest extends KernelTestCase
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
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::NEW), [
            'feedUrl' => self::NEW,
            'tags' => ['News'],
            'createdAt' => '2026-11-25T10:00:00.000Z',
        ]);
        // The visit that indexes both feeds, which no reading reached yet.
        self::service(FollowedFeeds::class)->of(self::alice());
    }

    public function testTheKeptFeedKeepsItsBacklogAndTheIndexKeepsTheOldFeedUnderIt(): void
    {
        FakeSentryTransport::reset();
        self::service(Connection::class)
            ->executeStatement("UPDATE feed SET failure = 'not_found', suggested_url = ? WHERE url = ?", [
                self::NEW,
                self::OLD,
            ]);

        $this->merge();
        \Sentry\traceMetrics()->flush();

        $records = FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);
        static::assertSame([self::key(self::NEW)], array_keys($records));
        static::assertSame([['Letters', 'News'], '2026-11-20T10:00:00.000Z'], [
            $records[self::key(self::NEW)]['tags'] ?? null,
            $records[self::key(self::NEW)]['createdAt'] ?? null,
        ]);
        static::assertSame([[self::NEW, 0]], self::index());
        static::assertSame(1, self::moves());
        static::assertSame(1, FakeSentryTransport::counter('feed.address_suggestion.used'));
    }

    public function testAMergeWhoseFirstWriteFailsChangesNothing(): void
    {
        FakeRepository::failWrite(1);

        try {
            $this->merge();
            static::fail('The merge was written.');
        } catch (ProviderUnreachable|WriteRefused) {
            static::assertCount(2, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
            static::assertCount(2, self::index());
            static::assertSame(0, self::moves());
        }
    }

    public function testAnOldRecordThatStaysIsSaidOnceTheSubscriptionsAreMerged(): void
    {
        FakeRepository::failWrite(2);

        try {
            $this->merge();
            static::fail('The old record was deleted.');
        } catch (OldAddressKept) {
            $records = FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);
            static::assertCount(2, $records);
            static::assertSame(['Letters', 'News'], $records[self::key(self::NEW)]['tags'] ?? null);
            static::assertSame(1, self::moves());
        }
    }

    private function merge(): void
    {
        $subscriptions = self::service(Subscriptions::class)->of(self::alice())->subscriptions;
        $find = static fn(string $feed): Subscription => (
            array_find(
                $subscriptions,
                static fn(Subscription $subscription): bool => $subscription->key() === self::key($feed),
            ) ?? throw new \LogicException("Alice does not follow {$feed}.")
        );
        $feed = new Feed(FeedAddress::tryFrom(self::NEW) ?? throw new \LogicException(), 'The newsletter', null);
        $edit = new Edit(null, Categories::of(['Letters', 'News']), Visibility::Public);

        self::service(SubscriptionMerge::class)->merge($find(self::OLD), $edit->at($feed)->into($find(self::NEW)));
    }

    /**
     * @return list<array{string, int}> the address and the skip of the backlog of each feed of the index of Alice
     */
    private static function index(): array
    {
        /** @var list<array{string, int}> */
        return self::service(Connection::class)
            ->fetchAllNumeric(
                'SELECT feed.url, account_feed.skips_backlog FROM account_feed JOIN feed USING (feed_id) ORDER BY feed.url',
            );
    }

    private static function moves(): int
    {
        return (int) self::service(Connection::class)->fetchOne('SELECT COUNT(*) FROM moved_feed');
    }

    private static function key(string $feed): string
    {
        return (FeedAddress::tryFrom($feed) ?? throw new \LogicException())->recordKey();
    }
}
