<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\Space\SpaceSupport;
use App\Feed\Refresh\RefreshFeeds;
use App\Feed\Refresh\RefreshFeedsHandler;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * An import from the file to the account: the page of the import writes what the worker opened, then sums it up. The
 * transports are synchronous in the tests: the validation opens every line, and the page writes them.
 */
final class ImportTest extends WebTestCase
{
    use WritesTheImport;
    use ResetsRateLimiters;
    use ResetsTheReading;

    private const string BLOG_A = 'https://blog-a.fake.test/feed.xml';
    private const string BLOG_B = 'https://blog-b.fake.test/atom.xml';
    private const string MOVED = 'https://new.fake.test/feed.xml';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        FakeWeb::feed(self::BLOG_A, title: 'Blog A', items: [['guid' => 'a-1'], ['guid' => 'a-2']]);
        FakeWeb::redirect('https://old.fake.test/feed.xml', to: self::MOVED);
        FakeWeb::rssFeed(self::MOVED, title: 'Moved', site: 'https://new.fake.test/');
    }

    public function testEachFeedGoesWhereItsChoiceSaysAndArticlesSumsUpTheImport(): void
    {
        $this->signIn();
        $this->importFixture('miniflux.opml');
        $this->startImport(['https://old.fake.test/feed.xml' => 'private']);

        $summary = $this->write();

        static::assertSame(
            [self::key(self::BLOG_A), self::key(self::BLOG_B)],
            self::keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
        static::assertSame(
            [self::key(self::MOVED)],
            self::keys(FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
        static::assertSame('Import done', $summary->filter('[data-test="import-summary"] h2')->text());
        static::assertSame(
            '2 feeds followed in public',
            $summary->filter('[data-test="import-summary-public"]')->text(),
        );
        static::assertSame(
            '1 feed followed in private',
            $summary->filter('[data-test="import-summary-private"]')->text(),
        );
        static::assertSame(
            "1 feed doesn\u{2019}t answer: you follow it all the same, and Subscriptions marks it as not responding",
            $summary->filter('[data-test="import-summary-failing"]')->text(),
        );
        static::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM opml_import_line'));
    }

    public function testTheSubscriptionsKeepTheOrderOfTheFileAndTheFailingOneIsMarked(): void
    {
        $this->signIn();
        $this->importFixture('miniflux.opml');
        $this->startImport();
        $this->write();

        $this->client->request('GET', uri: '/subscriptions');

        static::assertSame(
            ['Blog A', 'Blog B', 'Moved'],
            $this->client
                ->getCrawler()
                ->filter('[data-test="feed-title"]')
                ->each(static fn(Crawler $title): string => $title->text()),
        );
        self::assertSelectorTextContains('[data-test="feed-failure"]', text: 'Not responding');
    }

    public function testTheArticlesAlreadyPublishedAreNeitherUnreadNorReadButTheNextOnesAreUnread(): void
    {
        $this->signIn();
        $this->importFixture('miniflux.opml');
        $this->startImport();
        $this->write();
        $this->client->request('GET', uri: '/subscriptions');

        static::assertSame([0, 0], self::readState());

        FakeWeb::feed(self::BLOG_A, title: 'Blog A', items: [['guid' => 'a-3'], ['guid' => 'a-1'], ['guid' => 'a-2']]);
        self::readAgain(self::BLOG_A);

        static::assertSame([1, 0], self::readState());
    }

    public function testAFeedThatDidNotAnswerBringsNoUnreadArticleOnceItAnswers(): void
    {
        $this->signIn();
        $this->importFixture('miniflux.opml');
        $this->startImport();
        $this->write();
        $this->client->request('GET', uri: '/subscriptions');

        FakeWeb::feed(self::BLOG_B, title: 'Blog B', items: [['guid' => 'b-1'], ['guid' => 'b-2']]);
        self::readAgain(self::BLOG_B);

        static::assertSame([0, 0], self::readState());

        FakeWeb::feed(self::BLOG_B, title: 'Blog B', items: [['guid' => 'b-3'], ['guid' => 'b-1'], ['guid' => 'b-2']]);
        self::readAgain(self::BLOG_B);

        static::assertSame([1, 0], self::readState());
    }

    public function testAProviderWithoutSpacesKeepsThePrivateFeedsInRssBase(): void
    {
        FakeSpaces::serve(SpaceSupport::Absent);
        FakeAuthorizationServer::grantOnly('atproto repo:io.rssbase.feed.subscription');
        $this->signIn();
        $this->importFixture('miniflux.opml');
        $this->startImport(['https://old.fake.test/feed.xml' => 'private']);

        $summary = $this->write();

        static::assertSame(
            [self::MOVED],
            self::connection()->fetchFirstColumn('SELECT feed_url FROM private_subscription'),
        );
        static::assertStringContainsString(
            '1 private feed kept by RssBase',
            $summary->filter('[data-test="import-summary-kept"]')->text(),
        );
    }

    /**
     * The hourly reading of the feed, as if the last one was an hour ago, by a worker that loads the feed anew.
     */
    private static function readAgain(string $feed): void
    {
        self::connection()->executeStatement("UPDATE feed SET last_fetched_at = datetime('now', '-1 hour')");
        $doctrine = self::getContainer()->get('doctrine');
        static::assertInstanceOf(ManagerRegistry::class, $doctrine);
        $doctrine->getManager()->clear();
        $handler = self::getContainer()->get(RefreshFeedsHandler::class);
        static::assertInstanceOf(RefreshFeedsHandler::class, $handler);
        $handler(new RefreshFeeds([self::key($feed)]));
    }

    /**
     * @return array{int, int} the unread and the read articles of Alice
     */
    private static function readState(): array
    {
        return [
            (int) self::connection()->fetchOne('SELECT COUNT(*) FROM account_article WHERE unread = 1'),
            (int) self::connection()->fetchOne('SELECT COUNT(*) FROM account_article WHERE read_at IS NOT NULL'),
        ];
    }

    /**
     * @param array<string, mixed> $records
     *
     * @return list<string>
     */
    private static function keys(array $records): array
    {
        $keys = array_map(strval(...), array_keys($records));
        sort($keys);

        return $keys;
    }
}
