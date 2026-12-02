<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The PDS of Alice serves spaces, but her provider refuses the permission of the library (invalid_scope): RssBase
 * treats it as a provider without spaces, not as a refusal of Alice.
 */
final class PermissionRefusedByProviderTest extends WebTestCase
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
    }

    public function testAPrivateSubscriptionIsKeptByRssBaseWithoutAskingForAnApproval(): void
    {
        FakeAuthorizationServer::store()->refusesSpaces = true;
        $this->signIn();
        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorNotExists('[data-test="library-missing"]');

        $this->client->submitForm('Subscribe', ['address' => self::FEED, 'private' => '1']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('[data-test="subscriptions-notice"]', text: 'kept by RssBase');
        self::assertSelectorNotExists('[data-test="reauthorize"]');
        static::assertCount(1, self::kept());
    }

    public function testALoginWithoutThePermissionKeepsTheFeedsOfTheLibrary(): void
    {
        $this->signIn();
        $this->client->request('GET', uri: '/subscriptions');
        $this->client->submitForm('Subscribe', ['address' => self::FEED, 'private' => '1']);
        $this->client->followRedirect();
        static::assertSame(['space'], self::indexedPlaces());

        $this->client->getCookieJar()->clear();
        FakeAuthorizationServer::store()->refusesSpaces = true;
        $this->signIn();
        $this->client->request('GET', uri: '/feeds');

        static::assertSame(['space'], self::indexedPlaces());
        static::assertCount(1, FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    /**
     * @return list<string>
     */
    private static function indexedPlaces(): array
    {
        $connection = self::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        /** @var list<string> */
        return $connection->fetchFirstColumn('SELECT place FROM account_feed');
    }
}
