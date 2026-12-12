<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * What the writing of an import does when the account changed, does not answer, or when many feeds wait.
 */
final class ImportWritingTest extends WebTestCase
{
    use ResetsRateLimiters;
    use ResetsTheReading;
    use WritesTheImport;

    private const string BLOG_A = 'https://blog-a.fake.test/feed.xml';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        FakeWeb::feed(self::BLOG_A, title: 'Blog A', items: [['guid' => 'a-1']]);
    }

    public function testAFeedFollowedInTheMeantimeIsLeftAsItIs(): void
    {
        $this->signIn();
        $this->importFixture('miniflux.opml');
        $this->startImport();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::BLOG_A), [
            'feedUrl' => self::BLOG_A,
            'title' => 'Followed elsewhere',
            'createdAt' => '2026-11-20T10:00:00.000Z',
        ]);

        $summary = $this->write();

        static::assertSame(
            '1 feed you already followed',
            $summary->filter('[data-test="import-summary-already"]')->text(),
        );
        static::assertSame(
            'Followed elsewhere',
            FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)[self::key(
                self::BLOG_A,
            )]['title'] ?? null,
        );
    }

    public function testAWriteWhoseAnswerIsLostCountsWhatThePdsKept(): void
    {
        $this->signIn();
        $this->importOpml('<outline text="A" xmlUrl="https://blog-a.fake.test/feed.xml"/>');
        $this->startImport();
        // The PDS applies the writes, but its answer never comes back.
        FakeRepository::loseAnswerOf(1);

        $page = $this->write();
        $this->client->request('GET', uri: '/subscriptions');

        static::assertSame('1 feed followed in public', $page->filter('[data-test="import-summary-public"]')->text());
        static::assertSame(
            0,
            (int) self::connection()->fetchOne('SELECT COUNT(*) FROM account_article WHERE unread = 1'),
        );
    }

    public function testOnlyTheWritingThatEndsTheImportSumsItUpOnArticles(): void
    {
        $this->signIn();
        $this->importOpml('<outline text="A" xmlUrl="https://blog-a.fake.test/feed.xml"/>');
        $this->startImport();

        $articles = $this->write();

        static::assertSame('/feeds', $this->client->getRequest()->getPathInfo());
        static::assertSame(
            '1 feed followed in public',
            $articles->filter('[data-test="import-summary-public"]')->text(),
        );
        static::assertCount(0, $articles->filter('[data-test="import-summary-private"]'));
        // The page of the import left open in another tab.
        static::assertCount(0, $this->write()->filter('[data-test="import-summary"]'));
        static::assertSame('/feeds', $this->client->getRequest()->getPathInfo());
        $this->client->request('GET', uri: '/subscriptions/import');
        static::assertResponseRedirects('/subscriptions');
    }

    public function testAnAccountThatDoesNotAnswerKeepsTheLinesAndSaysSo(): void
    {
        $this->signIn();
        $this->importFixture('miniflux.opml');
        $this->startImport();
        FakeAtProtoNetwork::makeUnreachable('pds.fake.test');

        $page = $this->write();

        static::assertStringContainsString(
            "doesn\u{2019}t answer",
            $page->filter('[data-test="import-write-error"]')->text(),
        );
        static::assertSame('0 of 3 feeds imported', $page->filter('[data-test="import-count"]')->text());
        static::assertSame(3, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM opml_import_line'));
    }

    public function testMoreFeedsThanAWriteTakesGoInSeveralWrites(): void
    {
        $outlines = '';
        foreach (range(start: 1, end: 210) as $feed) {
            FakeWeb::rssFeed("https://many.fake.test/{$feed}.xml", title: "Feed {$feed}");
            $outlines .= "<outline text=\"Feed {$feed}\" xmlUrl=\"https://many.fake.test/{$feed}.xml\"/>";
        }
        $this->signIn();
        $this->importOpml($outlines);
        $this->startImport();

        $first = $this->write();

        static::assertSame('200 of 210 feeds imported', $first->filter('[data-test="import-count"]')->text());
        static::assertSame('Import done', $this->write()->filter('[data-test="import-summary"] h2')->text());
        static::assertCount(210, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testAWriteThatThePdsRefusesAsksForTheApprovalAgain(): void
    {
        // Every access token expires at once: the PDS refuses them, even refreshed.
        FakeAuthorizationServer::issueAccessTokensFor(0);
        $this->signIn();
        $this->importOpml('<outline text="A" xmlUrl="https://blog-a.fake.test/feed.xml"/>');
        $this->startImport();

        $page = $this->write();

        static::assertStringContainsString(
            'Approve RssBase again',
            $page->filter('[data-test="import-write-error"]')->text(),
        );
        static::assertCount(1, $page->filter('[data-test="import-write-error"] [data-test="reauthorize"]'));
        static::assertSame('0 of 1 feed imported', $page->filter('[data-test="import-count"]')->text());
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }
}
