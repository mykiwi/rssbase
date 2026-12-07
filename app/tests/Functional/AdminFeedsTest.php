<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedFailure;
use App\Repository\FeedReadingRepository;
use App\Repository\FeedRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * /admin/feeds and /admin/feeds/{key}, for the accounts that ADMIN_DIDS lists (Bob in the tests): the feeds whose last
 * reading failed, the most followed first, with the cause of their failure, and the history of the readings of any
 * feed.
 */
final class AdminFeedsTest extends WebTestCase
{
    use AddsArticles;
    use GetsServices;
    use ResetsTheReading;
    use SignsInThroughTheFakeProvider;

    private const string CAROL_DID = 'did:plc:carolcarolcarolcarolcaro';
    private const string DAVE_DID = 'did:plc:davedavedavedavedavedaved';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->client = static::createClient();
        self::resetTheReading();
    }

    public function testAnAdministratorSeesTheFailingFeedsTheMostFollowedFirstWithoutTheirReaders(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);
        self::addAccount(FakeAtProtoNetwork::ALICE_DID, seen: '-1 day');
        self::addAccount(self::CAROL_DID, seen: '-3 days');
        self::addAccount(self::DAVE_DID, seen: '-40 days');
        self::failing('https://refused.fake.test/feed.xml', FeedFailure::Unreachable, '403', '2026-12-01 10:00:00');
        self::failing('https://gone.fake.test/feed.xml', FeedFailure::NotFound, '404', null);
        self::failing('https://page.fake.test/', FeedFailure::Unreadable, 'not_a_feed', '2026-11-20 10:00:00');
        self::failing('https://old.fake.test/feed.xml', FeedFailure::Unreachable, null, '2026-11-02 10:00:00');
        self::failing('https://forgotten.fake.test/feed.xml', FeedFailure::Unreachable, 'dns', null);
        self::addArticles('https://fine.fake.test/feed.xml', count: 1, from: '2026-12-01 10:00:00');
        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, [
            'https://refused.fake.test/feed.xml' => 'Refused',
            'https://gone.fake.test/feed.xml' => null,
            'https://page.fake.test/' => null,
            'https://fine.fake.test/feed.xml' => null,
        ]);
        self::followInTheIndex(self::CAROL_DID, [
            'https://refused.fake.test/feed.xml' => null,
            'https://gone.fake.test/feed.xml' => null,
            'https://old.fake.test/feed.xml' => null,
            'https://fine.fake.test/feed.xml' => null,
        ]);
        self::followInTheIndex(self::DAVE_DID, ['https://forgotten.fake.test/feed.xml' => null]);

        self::connection()
            ->executeStatement("UPDATE feed SET title = 'Refused', site_url = 'https://refused.fake.test/' WHERE url = ?", [
                'https://refused.fake.test/feed.xml',
            ]);

        $this->client->request('GET', uri: '/admin/feeds');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="admin-feeds"][aria-current="page"]');
        static::assertSame(
            [
                ['https://gone.fake.test/feed.xml', 'not found · HTTP 404', '2 readers', 'Never read'],
                [
                    'Refused',
                    'unreachable · HTTP 403',
                    '2 readers',
                    'Last read on Dec 1, 2026',
                ],
                [
                    'https://old.fake.test/feed.xml',
                    'unreachable · unknown cause',
                    '1 reader',
                    'Last read on Nov 2, 2026',
                ],
                [
                    'https://page.fake.test/',
                    'unreadable · neither RSS nor Atom',
                    '1 reader',
                    'Last read on Nov 20, 2026',
                ],
            ],
            $this->client
                ->getCrawler()
                ->filter('[data-test="failing-feed"]')
                ->each(static fn(Crawler $row): array => [
                    $row->filter('[data-test="failing-feed-title"]')->text(),
                    $row->filter('[data-test="failing-feed-cause"]')->text(),
                    $row->filter('[data-test="failing-feed-readers"]')->text(),
                    $row->filter('[data-test="failing-feed-since"]')->text(),
                ]),
        );
        self::assertSelectorTextSame(
            '[data-test="failing-feed"]:nth-child(2) [data-test="failing-feed-site"]',
            text: 'https://refused.fake.test/',
        );
        $readerSince = new \DateTimeImmutable('-30 days');
        $counts = self::service(FeedRepository::class)->countReadByState($readerSince);
        static::assertSame(
            array_sum($counts) - $counts['ok'],
            \count($this->client->getCrawler()->filter('[data-test="failing-feed"]')),
        );
        $page = (string) $this->client->getResponse()->getContent();
        foreach ([FakeAtProtoNetwork::ALICE_DID, self::CAROL_DID, 'alice.fake.test', 'carol.fake.test'] as $reader) {
            static::assertStringNotContainsString($reader, $page);
        }
    }

    public function testTheFailingFeedsComeFiftyAtATime(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);
        self::addAccount(FakeAtProtoNetwork::ALICE_DID, seen: '-1 day');
        $feeds = [];
        for ($index = 1; $index <= 51; ++$index) {
            $feed = sprintf('https://feed%02d.fake.test/feed.xml', $index);
            self::failing(
                $feed,
                FeedFailure::Unreachable,
                'timeout',
                sprintf('2026-10-%02d 10:00:00', 1 + intdiv($index, num2: 2)),
            );
            $feeds[$feed] = null;
        }
        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, $feeds);

        $this->client->request('GET', uri: '/admin/feeds');

        self::assertSelectorCount(expectedCount: 50, selector: '[data-test="failing-feed"]');
        self::assertSelectorTextSame('[data-test="failing-feed-title"]', text: 'https://feed01.fake.test/feed.xml');

        $this->client->click($this->client->getCrawler()->filter('[data-test="feeds-next"]')->link());

        self::assertSelectorCount(expectedCount: 1, selector: '[data-test="failing-feed"]');
        self::assertSelectorTextSame('[data-test="failing-feed-title"]', text: 'https://feed51.fake.test/feed.xml');
        self::assertSelectorNotExists('[data-test="feeds-next"]');

        $this->client->request('GET', uri: '/admin/feeds?page=' . \PHP_INT_MAX);

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-test="failing-feed"]');
    }

    public function testAnAdministratorReadsTheHistoryOfAFeedThatTheyDoNotFollow(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);
        self::failing('https://refused.fake.test/feed.xml', FeedFailure::Unreachable, '403', '2026-12-01 10:00:00');
        $feedId = self::connection()->fetchOne('SELECT feed_id FROM feed');
        static::assertIsInt($feedId);
        $readings = self::service(FeedReadingRepository::class);
        $yesterday = new \DateTimeImmutable('yesterday 10:00', new \DateTimeZone('UTC'));
        $readings->countReading($feedId, null, $yesterday->modify('-1 day'));
        $readings->countReading($feedId, FeedFailure::Unreachable, $yesterday);

        $this->client->request(
            'GET',
            uri: '/admin/feeds/' . self::feedAddress('https://refused.fake.test/feed.xml')->recordKey(),
        );

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame(
            '[data-test="feed-failure"]',
            text: 'Not responding since December 1, 2026 · unreachable · HTTP 403',
        );
        self::assertSelectorCount(expectedCount: 1, selector: '[data-test="outage"]');
        self::assertSelectorExists(
            '[data-test="readings-grid"] [data-reading="failed"][data-date="' . $yesterday->format('Y-m-d') . '"]',
        );
        self::assertSelectorNotExists('[data-test="calendar-periods"]');
        self::assertSelectorNotExists('[data-test="article"]');

        $this->client->request('GET', uri: '/admin/feeds/unknown');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnAccountThatIsNotListedCannotSeeThem(): void
    {
        $this->signIn(FakeAtProtoNetwork::ALICE, FakeAtProtoNetwork::ALICE_DID);
        self::failing('https://refused.fake.test/feed.xml', FeedFailure::Unreachable, '403', null);

        $this->client->request('GET', uri: '/admin/feeds');
        self::assertResponseStatusCodeSame(403);

        $this->client->request(
            'GET',
            uri: '/admin/feeds/' . self::feedAddress('https://refused.fake.test/feed.xml')->recordKey(),
        );
        self::assertResponseStatusCodeSame(403);
    }

    private static function failing(string $feed, FeedFailure $failure, ?string $cause, ?string $lastSucceededAt): void
    {
        self::service(FeedRepository::class)->addMissing([self::feedAddress($feed)], new \DateTimeImmutable());
        self::connection()
            ->executeStatement('UPDATE feed SET failure = ?, failure_cause = ?, last_succeeded_at = ? WHERE url = ?', [
                $failure->value,
                $cause,
                $lastSucceededAt,
                $feed,
            ]);
    }

    private static function addAccount(string $did, string $seen): void
    {
        self::connection()
            ->executeStatement('INSERT INTO account (did, handle, last_login_at, last_seen_at) VALUES (?, ?, ?, ?)', [
                $did,
                substr($did, offset: 8, length: 5) . '.fake.test',
                new \DateTimeImmutable('-60 days')->format('Y-m-d H:i:s'),
                new \DateTimeImmutable($seen)->format('Y-m-d H:i:s'),
            ]);
    }

    private static function connection(): Connection
    {
        return self::service(Connection::class);
    }

    /**
     * The account that signs in is the only one: the others of the database come from other tests.
     */
    private function signIn(string $handle, string $did): void
    {
        self::answer($this->client, self::submitHandle($this->client, $handle), $did);
        self::connection()->executeStatement('DELETE FROM account WHERE did <> ?', [$did]);
    }
}
