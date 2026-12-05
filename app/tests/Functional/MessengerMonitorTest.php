<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The dashboard of the workers, for the accounts that ADMIN_DIDS lists: Bob in the tests (.env.test). /admin/messenger
 * shows it in a frame, under the menu of the tools.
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

    public function testAnAdministratorSeesTheDashboardInAFrameUnderTheMenuOfTheTools(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);

        $this->client->request('GET', uri: '/admin/messenger');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="admin-messenger"][aria-current="page"]');
        self::assertSelectorExists('iframe[data-test="messenger-frame"][src="/admin/messenger/monitor"]');

        $this->client->request('GET', uri: '/admin/messenger/monitor');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('title', text: 'Messenger Monitor: Dashboard');
    }

    #[DataProvider('pages')]
    public function testAnAccountThatIsNotListedCannotSeeIt(string $page): void
    {
        $this->signIn(FakeAtProtoNetwork::ALICE, FakeAtProtoNetwork::ALICE_DID);

        $this->client->request('GET', uri: $page);

        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('pages')]
    public function testAVisitorIsSentToTheLogin(string $page): void
    {
        $this->client->request('GET', uri: $page);

        self::assertResponseRedirects('/login');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'the frame' => ['/admin/messenger'];
        yield 'the dashboard' => ['/admin/messenger/monitor'];
    }

    private function signIn(string $handle, string $did): void
    {
        self::answer($this->client, self::submitHandle($this->client, $handle), $did);
    }
}
