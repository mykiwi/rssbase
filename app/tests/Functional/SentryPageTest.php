<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeSentryTransport;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * /admin/sentry, for the accounts that ADMIN_DIDS lists (Bob in the tests), and the answers of the site that send no
 * event to Sentry. FakeSentryTransport keeps the events. The three failures: SentryTriggersTest.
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

    public function testAnAdministratorSeesTheStateAndTheVersionWithoutSendingAnything(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);

        $this->client->request('GET', uri: '/admin/sentry');
        $this->client->request('GET', uri: '/admin/sentry');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('[data-test="sentry-active"]', text: 'Active, the errors of RssBase are sent');
        self::assertSelectorTextSame('[data-test="sentry-release"]', text: 'test-release');
        static::assertSame([], FakeSentryTransport::events());
    }

    public function testATriggerWithoutATokenIsRefusedWithoutAnEvent(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);

        $this->client->request('POST', uri: '/admin/sentry/exception');

        self::assertResponseStatusCodeSame(403);
        static::assertSame([], FakeSentryTransport::events());
    }

    public function testAnAccountThatIsNotListedCannotSeeThePageNorTriggerAnything(): void
    {
        $this->signIn(FakeAtProtoNetwork::ALICE, FakeAtProtoNetwork::ALICE_DID);

        foreach ([
            'GET /admin/sentry',
            'POST /admin/sentry/exception',
            'POST /admin/sentry/worker',
            'POST /admin/sentry/log',
        ] as $route) {
            [$method, $uri] = explode(' ', $route);
            $this->client->request($method, $uri);

            self::assertResponseStatusCodeSame(403, message: $route);
        }

        static::assertSame([], FakeSentryTransport::events());
    }

    public function testAVisitorIsSentToTheLogin(): void
    {
        foreach ([
            'GET /admin/sentry',
            'POST /admin/sentry/exception',
            'POST /admin/sentry/worker',
            'POST /admin/sentry/log',
        ] as $route) {
            [$method, $uri] = explode(' ', $route);
            $this->client->request($method, $uri);

            self::assertResponseRedirects('/login', message: $route);
        }

        static::assertSame([], FakeSentryTransport::events());
    }

    public function testAnUnknownAddressSendsNoEvent(): void
    {
        $this->client->request('GET', uri: '/an-address-that-does-not-exist');

        self::assertResponseStatusCodeSame(404);
        static::assertSame([], FakeSentryTransport::events());
    }

    private function signIn(string $handle, string $did): void
    {
        self::answer($this->client, self::submitHandle($this->client, $handle), $did);
    }
}
