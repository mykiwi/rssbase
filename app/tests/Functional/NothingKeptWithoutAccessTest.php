<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\Space\SpaceSupport;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Rule 17 of story 007: RssBase keeps a private subscription only when the provider offers no library, never to get
 * around a missing access, nor when the provider does not answer clearly.
 */
final class NothingKeptWithoutAccessTest extends WebTestCase
{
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
        FakeAuthorizationServer::grantOnly(self::REPOSITORY_ONLY);
    }

    public function testASessionWithoutTheAccessKeepsNothing(): void
    {
        $this->signIn();

        $this->subscribePrivately();

        self::assertSelectorTextContains('[data-test="subscribe-error"]', text: 'approve RssBase again');
        static::assertCount(1, $this->client->getCrawler()->filter('[data-test="reauthorize"]'));
        self::assertNothingKept();
    }

    public function testAProviderThatDoesNotAnswerClearlyKeepsNothingAndSaysSo(): void
    {
        FakeSpaces::serve(SpaceSupport::Unknown);
        $this->signIn();

        $this->subscribePrivately();

        self::assertSelectorTextContains('[data-test="subscribe-error"]', text: 'answer clearly');
        self::assertSelectorNotExists('[data-test="reauthorize"]');
        static::assertNotNull($this->client->getCrawler()->filter('[data-test="subscribe-private"]')->attr('checked'));
        self::assertNothingKept();
    }

    private function subscribePrivately(): void
    {
        $this->client->request('GET', uri: '/subscriptions');
        $this->client->submitForm('Subscribe', ['address' => self::FEED, 'private' => '1']);
    }

    private static function assertNothingKept(): void
    {
        static::assertSame([], self::kept());
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }
}
