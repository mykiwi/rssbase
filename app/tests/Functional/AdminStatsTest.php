<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Article\ArticleBodies;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * /admin, the numbers of RssBase for the accounts that ADMIN_DIDS lists (Bob in the tests), and the way to it: the
 * menu of the account, then the menu of the tools.
 */
final class AdminStatsTest extends WebTestCase
{
    use AddsArticles;
    use ResetsTheReading;
    use SignsInThroughTheFakeProvider;

    private const string BLOG = 'https://blog.fake.test/feed.xml';
    private const string NEWS = 'https://news.fake.test/feed.xml';
    private const string GONE = 'https://gone.fake.test/feed.xml';
    private const string CAROL_DID = 'did:plc:carolcarolcarolcarolcaro';
    private const string DAVE_DID = 'did:plc:davedavedavedavedavedave';
    private const array SIZES = [
        'sqlite-application',
        'sqlite-workers',
        'sqlite-articles',
        'sqlite-application-free',
        'sqlite-workers-free',
    ];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->client = static::createClient();
        self::resetTheReading();
    }

    public function testAnAdministratorSeesTheAccountsTheSubscriptionsTheFeedsAndTheArticles(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);
        $connection = self::connection();
        // Only the accounts of this test, and Bob never seen: his sign-in may have opened his articles.
        $connection->executeStatement('DELETE FROM account WHERE did <> ?', [FakeAtProtoNetwork::BOB_DID]);
        $connection->executeStatement('UPDATE account SET last_seen_at = NULL');
        self::addAccount(FakeAtProtoNetwork::ALICE_DID, seen: '-10 minutes');
        self::addAccount(self::CAROL_DID, seen: '-10 days');
        self::addAccount(self::DAVE_DID, seen: null);
        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, [self::BLOG => null, self::NEWS => null]);
        self::followInTheIndex(self::CAROL_DID, [self::BLOG => null]);
        self::followInTheIndex(self::DAVE_DID, [self::NEWS => null]);
        $connection->executeStatement("UPDATE account_feed SET place = 'local' WHERE account_id = (SELECT account_id FROM account WHERE did = ?)", [
            self::CAROL_DID,
        ]);
        $connection->executeStatement("UPDATE account_feed SET place = 'space' WHERE account_id = (SELECT account_id FROM account WHERE did = ?)", [
            self::DAVE_DID,
        ]);
        $connection->executeStatement("UPDATE feed SET failure = 'unreachable' WHERE url = ?", [self::NEWS]);
        $articles = self::addArticles(self::BLOG, count: 3, from: '2026-11-20 08:00');
        $bodies = self::getContainer()->get(ArticleBodies::class);
        static::assertInstanceOf(ArticleBodies::class, $bodies);
        $bodies->writeContents(self::feedAddress(self::BLOG)->recordKey(), [[
            $articles[0],
            str_repeat('<p>Hello</p>', times: 2000),
        ]]);
        // The file of a feed that is gone.
        $bodies->writeContents(self::feedAddress(self::GONE)->recordKey(), [[$articles[1], '<p>Bye</p>']]);

        $this->client->request('GET', uri: '/admin');

        self::assertResponseIsSuccessful();
        $stats = $this->stats();
        // The main figure of each card first.
        static::assertSame(
            [
                'accounts-readers' => '2',
                'accounts-seen-last-hour' => '1',
                'accounts-signed-in' => '4',
                'subscriptions-all' => '4',
                'subscriptions-repository' => '2',
                'subscriptions-space' => '1',
                'subscriptions-local' => '1',
                'feeds-read' => '2',
                'feeds-known' => '2',
                'feeds-ok' => '1',
                'feeds-unreachable' => '1',
                'feeds-unreadable' => '0',
                'feeds-not-found' => '0',
                'articles-stored' => '3',
                'sqlite-articles-files' => '2',
            ],
            array_diff_key($stats, array_flip(self::SIZES)),
        );
        // The sizes of the files depend on the databases of the suite.
        foreach (self::SIZES as $file) {
            static::assertMatchesRegularExpression('/^[\d.,]+ (bytes?|kB|MB|GB)$/', $stats[$file]);
        }
        // The largest first: the feed of the blog, then the file of no feed.
        static::assertSame(
            [self::BLOG, 'No feed for this file'],
            $this->client
                ->getCrawler()
                ->filter('[data-test="largest-content-site"]')
                ->each(static fn($site): string => trim($site->text())),
        );
        static::assertStringEndsWith(
            '.db',
            $this->client
                ->getCrawler()
                ->filter('[data-test="stat-sqlite-application"] [data-test="stat-file"]')
                ->text(),
        );
        self::assertSelectorTextSame('[data-test="stat-accounts-readers"] dt', text: 'Seen in the last 30 days');
        self::assertSelectorTextSame('[data-test="stat-feeds-unreachable"] dt', text: 'Unreachable');
    }

    public function testTheMenuOfTheAccountLeadsToTheToolsWhoseMenuLeadsToEachOfThem(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);

        $this->client->request('GET', uri: '/feeds');
        $this->client->click($this->client->getCrawler()->filter('[data-test="account-admin"]')->link());

        self::assertRouteSame('admin');
        self::assertSelectorExists('[data-test="admin-stats"][aria-current="page"]');
        $tools = $this->client->getCrawler()->filter('.ea-sidebar a.ea-sidebar-item-link');
        // The tools of production in a tab of their own (ADMIN_AI_QUOTA_URL, ADMIN_DEPLOYMENTS_URL and ADMIN_SENTRY_URL),
        // then the way back.
        static::assertSame(
            [
                '/admin',
                '/admin/accounts',
                '/admin/feeds',
                '/admin/language-model-call',
                '/admin/article-analysis',
                'https://ai.fake.test/rate-limit',
                '/admin/messenger',
                '/admin/sentry',
                '/admin/spaces',
                'https://deploy.fake.test/application',
                'https://errors.fake.test/issues',
                '/feeds',
            ],
            $tools->each(static fn($link): string => str_replace(
                'http://localhost',
                replace: '',
                subject: (string) $link->attr('href'),
            )),
        );
        static::assertSame(
            ['Quota of the Gemini API', 'Deployments', 'Sentry'],
            $tools->filter('[target="_blank"]')->each(static fn($link): string => trim($link->text())),
        );

        $this->client->click($tools->eq(7)->link());

        self::assertRouteSame('admin_sentry');
        self::assertSelectorExists('[data-test="admin-sentry"][aria-current="page"]');
        self::assertSelectorNotExists('[data-test="admin-stats"][aria-current]');
    }

    public function testAnAccountThatIsNotListedHasNoLinkAndCannotSeeThePage(): void
    {
        $this->signIn(FakeAtProtoNetwork::ALICE, FakeAtProtoNetwork::ALICE_DID);

        $this->client->request('GET', uri: '/feeds');
        self::assertSelectorNotExists('[data-test="account-admin"]');

        $this->client->request('GET', uri: '/admin');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAVisitorIsSentToTheLogin(): void
    {
        $this->client->request('GET', uri: '/admin');

        self::assertResponseRedirects('/login');
    }

    /**
     * @return array<string, string> the value of each number, by its name
     */
    private function stats(): array
    {
        $stats = [];
        $this->client
            ->getCrawler()
            ->filter('dl > [data-test^="stat-"]')
            ->each(static function ($stat) use (&$stats): void {
                $stats[substr((string) $stat->attr('data-test'), \strlen('stat-'))] = trim(
                    $stat->filter('[data-test="stat-value"]')->text(),
                );
            });

        return $stats;
    }

    private static function addAccount(string $did, ?string $seen): void
    {
        self::connection()
            ->executeStatement('INSERT INTO account (did, handle, last_login_at, last_seen_at) VALUES (?, ?, ?, ?)', [
                $did,
                substr($did, \strlen('did:plc:'), length: 8) . '.fake.test',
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
