<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\JsonObject;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeHub;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSkyreader;
use App\Tests\Integration\ResetsTheReading;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The test environment runs the import in the request of the login (config/packages/messenger.yaml).
 */
final class ImportOnLoginTest extends WebTestCase
{
    use ResetsTheReading;
    use SignsInThroughTheFakeProvider;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->client = static::createClient();
        self::resetTheReading();
    }

    public function testTheLoginOfANewAccountImportsItsFeedsOfSkyreader(): void
    {
        FakeSkyreader::follow(['https://a.example/feed' => null, 'https://b.example/feed' => 'atproto.shares']);

        $this->signIn();

        self::assertResponseIsSuccessful();
        static::assertSame(
            ['https://a.example/feed'],
            array_column(
                FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION),
                column_key: 'feedUrl',
            ),
        );
        // The end of the reading of the imported feed, then the end of the import, on the topic of the account.
        static::assertSame(
            [
                ['urn:rssbase:account:' . FakeAtProtoNetwork::ALICE_DID],
                ['urn:rssbase:account:' . FakeAtProtoNetwork::ALICE_DID],
            ],
            array_map(static fn($update): array => $update->getTopics(), FakeHub::updates()),
        );
    }

    public function testTheLoginOfAnAccountThatFollowsFeedsInRssBaseImportsNothing(): void
    {
        FakeSkyreader::follow(['https://a.example/feed' => null]);
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, key: 'known', value: [
            'feedUrl' => 'https://known.example/feed',
            'createdAt' => '2026-11-01T10:00:00Z',
        ]);

        $this->signIn();

        static::assertSame(
            ['known'],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
    }

    public function testAnAccountWithoutTheWritePermissionImportsNothing(): void
    {
        FakeSkyreader::follow(['https://a.example/feed' => null]);
        FakeAuthorizationServer::grantOnly('atproto');

        $this->signIn();

        self::assertResponseIsSuccessful();
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        static::assertSame([], FakeHub::updates());
    }

    public function testAnImportThatFailedHappensAtTheNextLogin(): void
    {
        FakeSkyreader::follow(['https://a.example/feed' => null]);
        FakeRepository::failWrite(1);

        $this->signIn();

        self::assertResponseIsSuccessful();
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));

        $this->client->getCookieJar()->clear();
        $this->signIn();

        static::assertCount(1, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testSubscriptionsListensForTheEndOfTheImportThatTheLoginStarted(): void
    {
        $this->signIn();
        $this->client->request('GET', uri: '/subscriptions');

        $list = $this->client->getCrawler()->filter('[data-test="feeds"]');
        $topic = 'urn:rssbase:account:' . FakeAtProtoNetwork::ALICE_DID;
        static::assertSame('account-listener live', $list->attr('data-controller'));
        static::assertSame(
            '/.well-known/mercure?match=' . rawurlencode($topic),
            $list->attr('data-account-listener-url-value'),
        );
        // The cookie that lets the page subscribe: on the host of the site, for the topic of the account alone.
        $cookie = array_find(
            $this->client->getResponse()->headers->getCookies(),
            static fn($cookie): bool => 'mercure_access_token' === $cookie->getName(),
        );
        static::assertNotNull($cookie);
        static::assertSame('/.well-known/mercure', $cookie->getPath());
        static::assertNull($cookie->getDomain());
        static::assertTrue($cookie->isSecure());
        static::assertTrue($cookie->isHttpOnly());
        static::assertSame('strict', $cookie->getSameSite());
        $payload = base64_decode(
            strtr(explode('.', (string) $cookie->getValue())[1] ?? '', from: '-_', to: '+/'),
            strict: true,
        );
        static::assertIsString($payload);
        $claims = JsonObject::fromJson($payload);
        $grant = $claims->objects('authorization_details')[0] ?? new JsonObject([]);
        static::assertSame(['subscribe'], $grant->strings('actions'));
        static::assertSame(
            [$topic],
            array_map(static fn(JsonObject $matcher): ?string => $matcher->string('match'), $grant->objects('topics')),
        );
        static::assertLessThanOrEqual(120, ($claims->int('exp') ?? 0) - time());
    }

    public function testSubscriptionsDoesNotListenWithoutAnImport(): void
    {
        FakeAuthorizationServer::grantOnly('atproto');

        $this->signIn();
        $this->client->request('GET', uri: '/subscriptions');

        static::assertSame('live', $this->client->getCrawler()->filter('[data-test="feeds"]')->attr('data-controller'));
        static::assertNull($this->client->getCookieJar()->get(
            'mercure_access_token',
            path: '/.well-known/mercure',
            domain: 'localhost',
        ));
    }

    private function signIn(): void
    {
        self::answer(
            $this->client,
            self::submitHandle($this->client, FakeAtProtoNetwork::ALICE),
            FakeAtProtoNetwork::ALICE_DID,
        );
    }
}
