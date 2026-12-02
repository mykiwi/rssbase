<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\Identity\Did;
use App\AtProto\Space\SpaceSupport;
use App\Feed\FeedAddress;
use App\Repository\PrivateSubscriptionRepository;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeSpaces;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Alice follows a feed in private while her provider serves no spaces: RssBase keeps the subscription.
 *
 * @require-extends WebTestCase
 */
trait KeepsAPrivateSubscriptionInRssBase
{
    use SubscribesThroughTheForm;

    private const string FEED = 'https://letters.fake.test/feed.xml?token=s3cr3t';
    private const string REPOSITORY_ONLY = 'atproto repo:io.rssbase.feed.subscription';

    /**
     * Alice signs in while her provider serves no spaces, and follows the feed in private.
     */
    private function keepOneInRssBase(): void
    {
        FakeSpaces::serve(SpaceSupport::Absent);
        FakeAuthorizationServer::grantOnly(self::REPOSITORY_ONLY);
        $this->signIn();
        $this->client->request('GET', uri: '/subscriptions');
        $this->client->submitForm('Subscribe', ['address' => self::FEED, 'private' => '1']);
        static::assertCount(1, self::kept());
    }

    /**
     * @return list<Subscription>
     */
    private static function kept(): array
    {
        $repository = self::getContainer()->get(PrivateSubscriptionRepository::class);
        static::assertInstanceOf(PrivateSubscriptionRepository::class, $repository);

        return $repository->findOf(Did::fromString(FakeAtProtoNetwork::ALICE_DID));
    }

    private static function key(): string
    {
        return (FeedAddress::tryFrom(self::FEED) ?? throw new \LogicException())->recordKey();
    }
}
