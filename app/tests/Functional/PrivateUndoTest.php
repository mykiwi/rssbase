<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\Identity\Did;
use App\Repository\PrivateSubscriptionRepository;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * "Undo" after unsubscribing from a private feed, when the place of the subscription changed meanwhile.
 */
final class PrivateUndoTest extends WebTestCase
{
    use GetsServices;
    use InteractsWithLiveComponents;
    use KeepsAPrivateSubscriptionInRssBase;
    use ResetsRateLimiters;
    use ResetsTheReading;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        FakeWeb::rssFeed(self::FEED, title: 'Letters', site: 'https://letters.fake.test/');
    }

    public function testALibraryThatNoLongerGrantsTheAccessAsksForTheApproval(): void
    {
        $this->signIn();
        $this->client->request('GET', uri: '/subscriptions');
        $this->client->submitForm('Subscribe', ['address' => self::FEED, 'private' => '1']);
        $list = $this->feedList()->call('unsubscribe', ['key' => self::key()]);

        $store = FakeAuthorizationServer::store();
        foreach (array_keys($store->accessTokens) as $token) {
            $store->accessTokens[$token]['scope'] = self::REPOSITORY_ONLY;
        }
        $render = $list->call('restore')->render()->crawler();

        static::assertStringContainsString(
            'Approve RssBase again',
            $render->filter('[data-test="feeds-error"]')->text(),
        );
        static::assertCount(1, $render->filter('[data-test="reauthorize"]'));
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testAFeedKeptAgainInAnotherTabIsRestoredOnce(): void
    {
        $this->keepOneInRssBase();
        [$subscription] = self::kept();
        $list = $this->feedList()->call('unsubscribe', ['key' => self::key()]);
        self::service(PrivateSubscriptionRepository::class)->add(
            Did::fromString(FakeAtProtoNetwork::ALICE_DID),
            $subscription,
        );

        $render = $list->call('restore')->render()->crawler();

        static::assertCount(0, $render->filter('[data-test="feeds-error"]'));
        static::assertCount(1, self::kept());
    }

    private function feedList(): TestLiveComponent
    {
        return $this->createLiveComponent('FeedList', client: $this->client);
    }
}
