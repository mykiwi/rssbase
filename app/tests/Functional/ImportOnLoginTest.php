<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeHub;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSkyreader;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The test environment runs the import in the request of the login (config/packages/messenger.yaml).
 */
final class ImportOnLoginTest extends WebTestCase
{
    use SignsInThroughTheFakeProvider;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->client = static::createClient();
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
        static::assertCount(1, FakeHub::updates());
        static::assertSame(['urn:rssbase:import:' . FakeAtProtoNetwork::ALICE_DID], FakeHub::updates()[0]->getTopics());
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

    private function signIn(): void
    {
        self::answer(
            $this->client,
            self::submitHandle($this->client, FakeAtProtoNetwork::ALICE),
            FakeAtProtoNetwork::ALICE_DID,
        );
    }
}
