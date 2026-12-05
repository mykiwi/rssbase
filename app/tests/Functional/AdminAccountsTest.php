<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * /admin/accounts, for the accounts that ADMIN_DIDS lists (Bob in the tests): the accounts, the newest first, and their
 * public subscriptions, never their private ones.
 */
final class AdminAccountsTest extends WebTestCase
{
    use AddsArticles;
    use ResetsTheReading;
    use SignsInThroughTheFakeProvider;

    private const string BLOG = 'https://blog.fake.test/feed.xml';
    private const string NEWS = 'https://news.fake.test/feed.xml';
    private const string CAROL_DID = 'did:plc:carolcarolcarolcarolcaro';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->client = static::createClient();
        self::resetTheReading();
    }

    public function testAnAdministratorSeesTheAccountsTheNewestFirstWithTheirPublicFeedsOnly(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);
        self::connection()->executeStatement('DELETE FROM account WHERE did <> ?', [FakeAtProtoNetwork::BOB_DID]);
        // Bob never seen: his sign-in may have opened his articles.
        self::connection()->executeStatement('UPDATE account SET last_seen_at = NULL');
        self::addAccount(FakeAtProtoNetwork::ALICE_DID, handle: 'alice.fake.test', seen: '-10 minutes');
        self::addAccount(self::CAROL_DID, handle: 'carol.fake.test', seen: null);
        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, [self::BLOG => 'The Blog', self::NEWS => null]);
        self::followInTheIndex(self::CAROL_DID, [self::NEWS => null]);
        // Alice keeps the news in RssBase, Carol in her library: both private.
        self::connection()
            ->executeStatement(
                "UPDATE account_feed SET place = 'local' WHERE feed_id = (SELECT feed_id FROM feed WHERE url = ?) AND account_id = (SELECT account_id FROM account WHERE did = ?)",
                [self::NEWS, FakeAtProtoNetwork::ALICE_DID],
            );
        self::connection()
            ->executeStatement("UPDATE account_feed SET place = 'space' WHERE account_id = (SELECT account_id FROM account WHERE did = ?)", [
                self::CAROL_DID,
            ]);

        $this->client->request('GET', uri: '/admin/accounts');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="admin-accounts"][aria-current="page"]');
        static::assertSame(
            [
                ['@carol.fake.test', 'No public feed', 'Never', []],
                ['@alice.fake.test', '1 public feed', 'Seen', ['The Blog']],
                ['@' . FakeAtProtoNetwork::BOB, 'No public feed', 'Never', []],
            ],
            $this->client
                ->getCrawler()
                ->filter('[data-test="account-row"]')
                ->each(static fn($row): array => [
                    trim($row->filter('[data-test="account-handle"]')->text()),
                    trim($row->filter('[data-test="account-feed-count"]')->text()),
                    explode(' ', trim($row->filter('[data-test="account-seen"]')->text()))[0],
                    $row->filter('[data-test="account-feed"] a')->each(static fn($feed): string => trim($feed->text())),
                ]),
        );
        self::assertSelectorNotExists('[data-test="accounts-next"]');
    }

    public function testTheAccountsComeFiftyAtATime(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);
        self::connection()->executeStatement('DELETE FROM account WHERE did <> ?', [FakeAtProtoNetwork::BOB_DID]);
        for ($index = 1; $index <= 55; ++$index) {
            self::addAccount("did:plc:account{$index}", "account{$index}.fake.test", seen: null);
        }

        $this->client->request('GET', uri: '/admin/accounts');

        self::assertSelectorCount(expectedCount: 50, selector: '[data-test="account-row"]');
        self::assertSelectorTextSame(
            '[data-test="account-row"] [data-test="account-handle"]',
            text: '@account55.fake.test',
        );

        $this->client->click($this->client->getCrawler()->filter('[data-test="accounts-next"]')->link());

        // The five oldest of the accounts added, then Bob, who signed in before them.
        self::assertSelectorCount(expectedCount: 6, selector: '[data-test="account-row"]');
        self::assertSelectorTextSame(
            '[data-test="account-row"] [data-test="account-handle"]',
            text: '@account5.fake.test',
        );
        self::assertSelectorNotExists('[data-test="accounts-next"]');
    }

    public function testAnAccountThatIsNotListedCannotSeeThem(): void
    {
        $this->signIn(FakeAtProtoNetwork::ALICE, FakeAtProtoNetwork::ALICE_DID);

        $this->client->request('GET', uri: '/admin/accounts');

        self::assertResponseStatusCodeSame(403);
    }

    private static function addAccount(string $did, string $handle, ?string $seen): void
    {
        self::connection()
            ->executeStatement('INSERT INTO account (did, handle, last_login_at, last_seen_at) VALUES (?, ?, ?, ?)', [
                $did,
                $handle,
                new \DateTimeImmutable('-60 days')->format('Y-m-d H:i:s'),
                null === $seen ? null : new \DateTimeImmutable($seen)->format('Y-m-d H:i:s'),
            ]);
    }

    private static function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function signIn(string $handle, string $did): void
    {
        self::answer($this->client, self::submitHandle($this->client, $handle), $did);
    }
}
