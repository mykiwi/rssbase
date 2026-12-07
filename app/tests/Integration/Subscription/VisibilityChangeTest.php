<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Identity\Handle;
use App\AtProto\OAuth\ClientIdentity;
use App\AtProto\Space\SpaceSupport;
use App\Feed\FeedAddress;
use App\Repository\AccountRepository;
use App\Security\AuthorizationFlow;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Subscription\Subscriptions;
use App\Subscription\VisibilityChange;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeTokens;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * A change of visibility never loses a subscription, whatever stops it and whatever a second device does meanwhile.
 */
final class VisibilityChangeTest extends KernelTestCase
{
    use GetsServices;
    use ResetsTheReading;

    private const string FEED = 'https://letters.fake.test/feed.xml?token=s3cr3t';

    private const array VALUE = [
        'feedUrl' => self::FEED,
        'title' => 'Letters',
        'createdAt' => '2026-11-20T10:00:00.000Z',
    ];

    private string $key;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetTheReading();
        $this->key = (FeedAddress::tryFrom(self::FEED) ?? throw new \LogicException())->recordKey();
        self::service(AccountRepository::class)
            ->recordLogin(
                Did::fromString(FakeAtProtoNetwork::ALICE_DID),
                Handle::fromString(FakeAtProtoNetwork::ALICE),
            );
    }

    /**
     * Each copy keeps the date, the chosen title and the categories; the fields that another client wrote stay private.
     */
    public function testAPublicSubscriptionMovesToTheLibraryAndBack(): void
    {
        $this->signIn();
        $value = [...self::VALUE, 'customTitle' => 'My letters', 'tags' => ['Paid'], 'source' => 'opml'];
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $this->key, $value);

        static::assertSame(Place::Space, self::service(VisibilityChange::class)->makePrivate($this->subscription()));
        static::assertSame([], self::inRepository());
        static::assertSame([$this->key], self::inLibrary());
        static::assertSame(Place::Space, $this->subscription()->copies->place());
        $private = FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)[$this->key] ?? [];

        self::service(VisibilityChange::class)->makePublic($this->subscription());
        static::assertSame([$this->key], self::inRepository());
        static::assertSame([], self::inLibrary());
        $public = FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)[$this->key] ?? [];

        foreach ([$private, $public] as $record) {
            static::assertSame('2026-11-20T10:00:00.000Z', $record['createdAt'] ?? null);
            static::assertSame('My letters', $record['customTitle'] ?? null);
            static::assertSame(['Paid'], $record['tags'] ?? null);
        }

        // The field of another client stays in the private record, and out of the public one.
        static::assertSame('opml', $private['source'] ?? null);
        static::assertArrayNotHasKey('source', $public);
    }

    public function testAProviderWithoutSpacesKeepsThePrivateSubscriptionInRssBase(): void
    {
        FakeSpaces::serve(SpaceSupport::Absent);
        FakeAuthorizationServer::grantOnly('atproto repo:io.rssbase.feed.subscription');
        $this->signIn();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $this->key, self::VALUE);

        static::assertSame(Place::Local, self::service(VisibilityChange::class)->makePrivate($this->subscription()));
        static::assertSame([], self::inRepository());
        static::assertSame(Place::Local, $this->subscription()->copies->place());
    }

    public function testAChangeThatStopsHalfWayLeavesTwoCopiesThatTheNextVisitRepairs(): void
    {
        $this->signIn();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $this->key, self::VALUE);
        FakeRepository::failWrite(1);

        try {
            self::service(VisibilityChange::class)->makePrivate($this->subscription());
            static::fail('The deletion of the public copy should fail.');
        } catch (ProviderUnreachable) {
            static::assertSame([$this->key], self::inRepository());
            static::assertSame([$this->key], self::inLibrary());
        }

        static::assertSame(Place::Space, $this->subscription()->copies->place());
        static::assertSame([], self::inRepository());
        static::assertSame([$this->key], self::inLibrary());
    }

    public function testAPrivateCopyThatASecondDeviceDeletesMeanwhileLeavesThePublicOne(): void
    {
        $this->signIn();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $this->key, self::VALUE);
        FakeRepository::beforeWrite(1, fn() => FakeSpaces::remove(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            $this->key,
        ));

        self::service(VisibilityChange::class)->makePrivate($this->subscription());

        static::assertSame([$this->key], self::inRepository());
        static::assertSame([], self::inLibrary());
    }

    public function testARepairWhosePrivateCopyVanishesWritesThePublicOneBack(): void
    {
        $this->signIn();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $this->key, self::VALUE);
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $this->key, self::VALUE);
        FakeRepository::beforeWrite(1, fn() => FakeSpaces::remove(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            $this->key,
        ));

        $this->subscription();

        static::assertSame([$this->key], self::inRepository());
        static::assertSame([], self::inLibrary());
    }

    private function signIn(): void
    {
        $scope = self::service(ClientIdentity::class)->scope->value;
        $tokens = FakeTokens::ofAlice(new MockHttpClient(new FakeAtProtoNetwork()), $scope);
        $session = new Session(new MockArraySessionStorage());
        self::service(AuthorizationFlow::class)->saveTokens($session, $tokens);
        $request = new Request();
        $request->setSession($session);
        self::service(RequestStack::class)->push($request);
    }

    /**
     * The subscription as the account reads it, which repairs it.
     */
    private function subscription(): Subscription
    {
        $read = self::service(Subscriptions::class)->of(Did::fromString(FakeAtProtoNetwork::ALICE_DID));

        return (
            array_find(
                $read->subscriptions,
                fn(Subscription $subscription): bool => $subscription->key() === $this->key,
            ) ?? throw new \LogicException('The account does not follow the feed.')
        );
    }

    /**
     * @return list<string>
     */
    private static function inRepository(): array
    {
        return array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    /**
     * @return list<string>
     */
    private static function inLibrary(): array
    {
        return array_keys(FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }
}
