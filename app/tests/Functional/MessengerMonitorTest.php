<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The dashboard of the workers, for the accounts that ADMIN_DIDS lists: Bob in the tests (.env.test).
 */
final class MessengerMonitorTest extends WebTestCase
{
    use SignsInThroughTheFakeProvider;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->client = static::createClient();
    }

    public function testAnAdministratorSeesTheDashboard(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);

        $this->client->request('GET', uri: '/admin/messenger');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('title', text: 'Messenger Monitor: Dashboard');
    }

    public function testAnAccountThatIsNotListedCannotSeeIt(): void
    {
        $this->signIn(FakeAtProtoNetwork::ALICE, FakeAtProtoNetwork::ALICE_DID);

        $this->client->request('GET', uri: '/admin/messenger');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAVisitorIsSentToTheLogin(): void
    {
        $this->client->request('GET', uri: '/admin/messenger');

        self::assertResponseRedirects('/login');
    }

    private function signIn(string $handle, string $did): void
    {
        self::answer($this->client, self::submitHandle($this->client, $handle), $did);
    }
}
