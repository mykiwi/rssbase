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

    private static function alice(): Did
    {
        return Did::fromString(FakeAtProtoNetwork::ALICE_DID);
    }
}
