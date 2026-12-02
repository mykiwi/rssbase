<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ReauthorizeTest extends WebTestCase
{
    use SubscribesThroughTheForm;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->client = static::createClient();
    }

    public function testAnAccountWithoutTheWritePermissionApprovesAgainAndComesBackWithIt(): void
    {
        FakeAuthorizationServer::grantOnly('atproto');
        $this->signIn();
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        $this->client->request('GET', uri: '/subscriptions');

        $this->client->submitForm('Approve again');
        $authorizationUrl = (string) $this->client->getResponse()->headers->get('Location');

        static::assertTrue(str_starts_with($authorizationUrl, FakeAuthorizationServer::AUTHORIZATION_ENDPOINT));
        static::assertSame(
            FakeAtProtoNetwork::ALICE,
            FakeAuthorizationServer::pushedRequest($authorizationUrl)['login_hint'] ?? null,
        );

        // This time, the provider grants what RssBase asks.
        FakeAuthorizationServer::store()->grantedScope = null;
        self::answer($this->client, $authorizationUrl, FakeAtProtoNetwork::ALICE_DID);

        // The approval comes back to "Subscriptions", where it was asked for.
        self::assertRouteSame('subscriptions');
        self::assertSelectorExists('form[data-test="subscribe"]');
    }

    public function testTheApprovalCannotBeAskedWithoutTheTokenOfTheForm(): void
    {
        FakeAuthorizationServer::grantOnly('atproto');
        $this->signIn();

        $this->client->request('POST', uri: '/subscriptions/reauthorize');

        self::assertResponseStatusCodeSame(403);
    }
}
