<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\Subscription\AccountPds;
use App\Subscription\Place;
use App\Subscription\Store\Stores;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\GetsServices;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The public subscriptions of an account, read in the repository of the PDS that RssBase keeps for it.
 */
final class RepositorySubscriptionsTest extends KernelTestCase
{
    use GetsServices;

    private const string OLD_PDS = 'https://old-pds.fake.test';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, 'blog.fake.test', [
            'feedUrl' => 'https://blog.fake.test/feed.xml',
            'createdAt' => '2026-11-24T10:00:00.000Z',
        ]);
    }

    public function testAnAccountThatMovedToAnotherPdsIsReadThere(): void
    {
        FakeAtProtoNetwork::addAccount(FakeAtProtoNetwork::ALICE, FakeAtProtoNetwork::ALICE_DID, pds: self::OLD_PDS);
        self::service(AccountPds::class)->of(self::alice());
        FakeAtProtoNetwork::addAccount(FakeAtProtoNetwork::ALICE, FakeAtProtoNetwork::ALICE_DID);

        $subscriptions = self::service(Stores::class)->of(Place::Repository)->of(self::alice());

        static::assertCount(1, $subscriptions);
        static::assertSame(FakeAtProtoNetwork::PDS, self::service(AccountPds::class)->of(self::alice())->value);
    }

    public function testAPdsThatFailsWhereTheAccountStillLivesFailsTheRead(): void
    {
        self::service(AccountPds::class)->of(self::alice());
        FakeAtProtoNetwork::makeUnreachable('pds.fake.test');

        $this->expectException(ProviderUnreachable::class);
        self::service(Stores::class)->of(Place::Repository)->of(self::alice());
    }

    public function testAPdsThatFailsWhileTheDirectoryDoesNotAnswerIsKept(): void
    {
        self::service(AccountPds::class)->of(self::alice());
        FakeAtProtoNetwork::makeUnreachable('pds.fake.test');
        FakeAtProtoNetwork::makeUnreachable('plc.directory');

        try {
            self::service(Stores::class)->of(Place::Repository)->of(self::alice());
            static::fail('The read of an unreachable PDS succeeded.');
        } catch (ProviderUnreachable) { // @mago-expect lint:no-empty-catch-clause
            // The PDS and the directory do not answer.
        }

        static::assertSame(FakeAtProtoNetwork::PDS, self::service(AccountPds::class)->of(self::alice())->value);
    }

    public function testARepositoryThatDidNotChangeIsNotListedAgain(): void
    {
        $store = self::service(Stores::class)->of(Place::Repository);
        $store->of(self::alice());
        $listings = self::listings();

        $subscriptions = $store->of(self::alice());

        static::assertCount(1, $subscriptions);
        static::assertSame($listings, self::listings());
    }

    public function testASubscriptionWrittenElsewhereShowsAtTheNextRead(): void
    {
        $store = self::service(Stores::class)->of(Place::Repository);
        $store->of(self::alice());

        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, 'news.fake.test', [
            'feedUrl' => 'https://news.fake.test/feed.xml',
            'createdAt' => '2026-11-25T10:00:00.000Z',
        ]);

        static::assertCount(2, $store->of(self::alice()));
    }

    public function testAPdsThatGivesNoRevisionIsListedAtEachRead(): void
    {
        FakeAtProtoNetwork::publish(
            FakeAtProtoNetwork::PDS . '/xrpc/com.atproto.sync.getLatestCommit?did=' . FakeAtProtoNetwork::ALICE_DID,
            ['error' => 'MethodNotImplemented'],
            status: 501,
        );
        $store = self::service(Stores::class)->of(Place::Repository);
        $store->of(self::alice());
        $listings = self::listings();

        static::assertCount(1, $store->of(self::alice()));
        static::assertSame($listings + 1, self::listings());
    }

    private static function listings(): int
    {
        return \count(array_filter(FakeAtProtoNetwork::requests(), static fn(string $request): bool => str_contains(
            $request,
            '/xrpc/com.atproto.repo.listRecords',
        )));
    }

    private static function alice(): Did
    {
        return Did::fromString(FakeAtProtoNetwork::ALICE_DID);
    }
}
