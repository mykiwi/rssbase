<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\Identity\Did;
use App\AtProto\Space\SpaceSupport;
use App\Feed\FeedAddress;
use App\Repository\PrivateSubscriptionRepository;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * "Subscriptions" lists the feeds of every place that the session may read: the repository, the library, and RssBase.
 */
final class PrivateSubscriptionsListTest extends WebTestCase
{
    use GetsServices;
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    private const string PUBLIC_FEED = 'https://public.fake.test/feed.xml';
    private const string PRIVATE_FEED = 'https://private.fake.test/feed.xml?token=s3cr3t';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        self::put(FakeRepository::put(...), self::PUBLIC_FEED, title: 'Public', createdAt: '2026-11-20T10:00:00.000Z');
    }

    public function testTheFeedsOfTheLibraryAreListedWithThePublicOnes(): void
    {
        self::put(FakeSpaces::put(...), self::PRIVATE_FEED, title: 'Private', createdAt: '2026-11-22T10:00:00.000Z');
        $this->signIn();

        $this->client->request('GET', uri: '/subscriptions');

        static::assertSame(['Private', 'Public'], $this->titles());
    }

    public function testAFeedInTheRepositoryAndInTheLibraryIsListedOnce(): void
    {
        self::put(FakeSpaces::put(...), self::PUBLIC_FEED, title: 'Public', createdAt: '2026-11-20T10:00:00.000Z');
        $this->signIn();

        $this->client->request('GET', uri: '/subscriptions');

        static::assertSame(['Public'], $this->titles());
    }

    public function testASessionWithoutTheAccessDoesNotListTheLibrary(): void
    {
        self::put(FakeSpaces::put(...), self::PRIVATE_FEED, title: 'Private', createdAt: '2026-11-22T10:00:00.000Z');
        FakeAuthorizationServer::grantOnly('atproto repo:io.rssbase.feed.subscription');
        $this->signIn();

        $this->client->request('GET', uri: '/subscriptions');

        static::assertSame(['Public'], $this->titles());
        self::assertSelectorExists('[data-test="library-missing"]');
        $this->client->request('GET', uri: '/feeds');
        self::assertSelectorExists('[data-test="library-missing"]');
    }

    public function testTheFeedsThatRssBaseKeepsAreListed(): void
    {
        FakeSpaces::serve(SpaceSupport::Absent);
        $this->signIn();
        $feed = FeedAddress::tryFrom(self::PRIVATE_FEED) ?? throw new \LogicException();
        self::service(PrivateSubscriptionRepository::class)->add(
            Did::fromString(FakeAtProtoNetwork::ALICE_DID),
            new Subscription(
                $feed,
                'Kept',
                null,
                new \DateTimeImmutable('2026-11-22T10:00:00Z'),
                Copies::one(Place::Local, $feed->recordKey()),
            ),
        );

        $this->client->request('GET', uri: '/subscriptions');

        static::assertSame(['Kept', 'Public'], $this->titles());
    }

    /**
     * @param \Closure(string, string, string, array<array-key, mixed>): void $put
     */
    private static function put(\Closure $put, string $address, string $title, string $createdAt): void
    {
        $feed = FeedAddress::tryFrom($address) ?? throw new \LogicException();
        $put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $feed->recordKey(), [
            'feedUrl' => $feed->value,
            'title' => $title,
            'createdAt' => $createdAt,
        ]);
    }

    /**
     * @return list<string>
     */
    private function titles(): array
    {
        return $this->client
            ->getCrawler()
            ->filter('[data-test="feed-title"]')
            ->each(static fn($title): string => $title->text());
    }
}
