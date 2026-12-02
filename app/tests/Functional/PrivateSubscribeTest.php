<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\Space\SpaceSupport;
use App\Feed\FeedAddress;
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
 * Subscribing with "Private" checked, through the form of "Subscriptions", as a browser without JavaScript does.
 */
final class PrivateSubscribeTest extends WebTestCase
{
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    private const string FEED = 'https://letters.fake.test/feed.xml?token=s3cr3t';
    private const string REPOSITORY_ONLY = 'atproto repo:io.rssbase.feed.subscription';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        FakeWeb::rssFeed(self::FEED, title: 'Letters', site: 'https://letters.fake.test/');
    }

    public function testAPrivateSubscriptionGoesToTheLibrary(): void
    {
        $this->signIn();

        $this->subscribePrivately();

        self::assertRouteSame('subscriptions');
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        static::assertSame(
            [self::key()],
            array_keys(FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
        self::assertSelectorTextSame('[data-test="private-badge"]', text: 'Private');
    }

    public function testAProviderWithoutSpacesKeepsItInRssBaseAndSaysSo(): void
    {
        FakeSpaces::serve(SpaceSupport::Absent);
        FakeAuthorizationServer::grantOnly(self::REPOSITORY_ONLY);
        $this->signIn();

        $this->subscribePrivately();

        self::assertSelectorTextContains(
            '[data-test="subscriptions-notice"]',
            text: 'kept by RssBase, not in your account',
        );
        // A message that a screen reader reads when it can, not an alert that interrupts it.
        self::assertSelectorExists('[data-test="subscriptions-notice"][role="status"]');
        self::assertSelectorTextSame('[data-test="feed-title"]', text: 'Letters');
        self::assertSelectorTextSame('[data-test="private-badge"]', text: 'Private');
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testASessionWithoutTheAccessAsksForTheApprovalAndComesBackWithTheForm(): void
    {
        FakeAuthorizationServer::grantOnly(self::REPOSITORY_ONLY);
        $this->signIn();

        $this->subscribePrivately();

        self::assertSelectorTextContains('[data-test="subscribe-error"]', text: 'approve RssBase again');
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));

        $this->client->submitForm('Approve again');
        FakeAuthorizationServer::store()->grantedScope = null;
        self::answer(
            $this->client,
            (string) $this->client->getResponse()->headers->get('Location'),
            FakeAtProtoNetwork::ALICE_DID,
        );

        self::assertRouteSame('subscriptions');
        static::assertSame(self::FEED, $this->client->getCrawler()->filter('#address')->attr('value'));
        static::assertNotNull($this->client->getCrawler()->filter('[data-test="subscribe-private"]')->attr('checked'));
        self::assertSelectorNotExists('[data-test="subscribe-error"]');
    }

    public function testARefusalAtTheProviderKeepsNothingAndSaysWhy(): void
    {
        FakeAuthorizationServer::grantOnly(self::REPOSITORY_ONLY);
        $this->signIn();
        $this->subscribePrivately();

        $this->client->submitForm('Approve again');
        self::answer(
            $this->client,
            (string) $this->client->getResponse()->headers->get('Location'),
            FakeAtProtoNetwork::ALICE_DID,
        );

        self::assertRouteSame('subscriptions');
        self::assertSelectorTextContains('[data-test="subscribe-error"]', text: 'approve RssBase again');
        // A notice of the page, which no screen reader announces as an alert.
        self::assertSelectorExists('[data-test="library-missing"][role="note"]');
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testAFeedFollowedInPublicIsAlreadyFollowedInPrivate(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), [
            'feedUrl' => self::FEED,
            'createdAt' => '2026-11-20T10:00:00.000Z',
        ]);
        $this->signIn();

        $this->subscribePrivately();

        self::assertSelectorTextSame('[data-test="subscribe-error"]', text: 'You already follow this feed.');
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testAFeedAlreadyFollowedNeedsNoApprovalToSaySo(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), [
            'feedUrl' => self::FEED,
            'createdAt' => '2026-11-20T10:00:00.000Z',
        ]);
        FakeAuthorizationServer::grantOnly(self::REPOSITORY_ONLY);
        $this->signIn();

        $this->subscribePrivately();

        self::assertSelectorTextSame('[data-test="subscribe-error"]', text: 'You already follow this feed.');
    }

    public function testTheChoiceAmongSeveralFeedsKeepsPrivate(): void
    {
        FakeWeb::page('https://letters.fake.test/', feeds: [
            'Letters' => '/feed.xml?token=s3cr3t',
            'Comments' => '/comments.xml',
        ]);
        $this->signIn();
        $this->client->request('GET', uri: '/subscriptions');

        $this->client->submitForm('Subscribe', ['address' => 'https://letters.fake.test/', 'private' => '1']);
        $this->client->submitForm('Follow this feed');
        $this->client->followRedirect();

        static::assertSame(
            [self::key()],
            array_keys(FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
    }

    private function subscribePrivately(): void
    {
        $this->client->request('GET', uri: '/subscriptions');
        $this->client->submitForm('Subscribe', ['address' => self::FEED, 'private' => '1']);

        if ($this->client->getResponse()->isRedirection()) {
            $this->client->followRedirect();
        }
    }

    private static function key(): string
    {
        return (FeedAddress::tryFrom(self::FEED) ?? throw new \LogicException())->recordKey();
    }
}
