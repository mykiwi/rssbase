<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeSentryTransport;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The events that reach Sentry, kept by FakeSentryTransport.
 */
final class SentryPageTest extends WebTestCase
{
    use SignsInThroughTheFakeProvider;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->client = static::createClient();
    }

    public function testAnUnknownAddressSendsNoEvent(): void
    {
        $this->client->request('GET', uri: '/an-address-that-does-not-exist');

        self::assertResponseStatusCodeSame(404);
        static::assertSame([], FakeSentryTransport::events());
    }

    public function testARefusedAccessSendsNoEvent(): void
    {
        $this->signIn(FakeAtProtoNetwork::ALICE, FakeAtProtoNetwork::ALICE_DID);

        $this->client->request('GET', uri: '/admin/messenger');

        self::assertResponseStatusCodeSame(403);
        static::assertSame([], FakeSentryTransport::events());
    }

    public function testAVisitorSentToTheLoginSendsNoEvent(): void
    {
        $this->client->request('GET', uri: '/admin/messenger');

        self::assertResponseRedirects('/login');
        static::assertSame([], FakeSentryTransport::events());
    }

    private function signIn(string $handle, string $did): void
    {
        self::answer($this->client, self::submitHandle($this->client, $handle), $did);
    }
}
