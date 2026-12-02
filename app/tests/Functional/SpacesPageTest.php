<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\Space\SpaceSupport;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeSpaces;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * /admin/spaces, for the accounts that ADMIN_DIDS lists (Bob in the tests): the state of the library of the account,
 * and a round trip in it.
 */
final class SpacesPageTest extends WebTestCase
{
    use SignsInThroughTheFakeProvider;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->client = static::createClient();
    }

    public function testTheTrialWritesReadsAndDeletesARecordInTheLibrary(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);
        $this->client->request('GET', uri: '/admin/spaces');
        self::assertSelectorTextSame('[data-test="spaces-support"]', text: 'Served by the PDS');
        self::assertSelectorTextSame('[data-test="spaces-access"]', text: 'Granted to this session');

        $this->client->submitForm('Run the trial');

        self::assertResponseIsSuccessful();
        static::assertSame(
            ['Records listed 0', 'Written Yes', 'Read back Yes', 'Deleted Yes', 'Gone Yes'],
            $this->client
                ->getCrawler()
                ->filter('[data-test="spaces-outcome"]')
                ->each(static fn($line): string => (string) preg_replace(
                    '/\s+/',
                    replacement: ' ',
                    subject: trim($line->text()),
                )),
        );
        static::assertTrue(FakeSpaces::exists(FakeAtProtoNetwork::BOB_DID));
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::BOB_DID, Subscription::COLLECTION));
    }

    public function testASessionWithoutTheAccessSeesTheTrialRefused(): void
    {
        FakeAuthorizationServer::grantOnly('atproto repo:io.rssbase.feed.subscription');
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);
        $this->client->request('GET', uri: '/admin/spaces');
        self::assertSelectorTextSame('[data-test="spaces-access"]', text: 'Not granted to this session');

        $this->client->submitForm('Run the trial');

        self::assertSelectorTextContains('[data-step="list"]', text: 'refused the space');
        static::assertFalse(FakeSpaces::exists(FakeAtProtoNetwork::BOB_DID));
    }

    public function testAPdsWithoutSpacesIsShown(): void
    {
        FakeSpaces::serve(SpaceSupport::Absent);
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);

        $this->client->request('GET', uri: '/admin/spaces');

        self::assertSelectorTextSame('[data-test="spaces-support"]', text: 'Not served by the PDS');
    }

    public function testOnlyAnAdministratorWithTheTokenOfTheFormRunsTheTrial(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);
        $this->client->request('POST', uri: '/admin/spaces/trial');
        self::assertResponseStatusCodeSame(403);

        $this->client->getCookieJar()->clear();
        $this->signIn(FakeAtProtoNetwork::ALICE, FakeAtProtoNetwork::ALICE_DID);
        $this->client->request('GET', uri: '/admin/spaces');
        self::assertResponseStatusCodeSame(403);
        static::assertFalse(FakeSpaces::exists(FakeAtProtoNetwork::ALICE_DID));
    }

    private function signIn(string $handle, string $did): void
    {
        self::answer($this->client, self::submitHandle($this->client, $handle), $did);
    }
}
