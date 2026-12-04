<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\AtProto\Identity\Did;
use App\Repository\OpmlImportRepository;
use App\Subscription\Import\OpmlFile;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use Playwright\Network\RequestInterface;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

/**
 * An OPML file of Miniflux, from its review to the summary of its import: the review sets a folder at once, and the
 * page of the import writes the feeds when the Mercure hub tells it, then leads to "Articles", which sums them up.
 */
final class ImportBrowserTest extends PlaywrightTestCase
{
    use BrowsesMyFeeds;

    public function testAFolderSetAtOnceThenTheImportEndsOnArticlesWithItsSummary(): void
    {
        FakeWeb::rssFeed('https://blog-a.fake.test/feed.xml', title: 'Blog A');
        FakeWeb::redirect('https://old.fake.test/feed.xml', to: 'https://new.fake.test/feed.xml');
        FakeWeb::rssFeed('https://new.fake.test/feed.xml', title: 'Moved');
        $page = $this->signIn();
        // The file as its form would send it: the requests that the browser of the tests hands to the kernel carry no
        // content for a file, and the functional tests cover the form (ImportReviewTest).
        $file = OpmlFile::read((string) file_get_contents(\dirname(__DIR__) . '/Fixtures/opml/miniflux.opml'));
        $feeds = $file->feeds ?? [];
        if ([] === $feeds) {
            static::fail('The fixture lists no feed.');
        }

        $imports = static::getContainer()->get(OpmlImportRepository::class);
        static::assertInstanceOf(OpmlImportRepository::class, $imports);
        $imports->review(
            Did::fromString(FakeAtProtoNetwork::ALICE_DID),
            $feeds,
            invalid: 0,
            now: new \DateTimeImmutable(),
        );
        $page->goto(self::SITE . '/subscriptions/import');

        $page->getByRole('button', ['name' => 'Make all of Tech private'])->click();
        expect($page->getByRole('group', ['name' => 'Moved'])->getByLabel('Private'))->toBeChecked();
        expect($page->getByRole('group', ['name' => 'Blog A'])->getByLabel('Public'))->toBeChecked();
        $page->getByRole('button', ['name' => 'Ignore all of All'])->click();
        $page->getByRole('group', ['name' => 'Blog A'])->getByLabel('Public')->check();

        $requests = [];
        $page->events()->onRequest(static function (RequestInterface $request) use (&$requests): void {
            $requests[] = $request->url();
        });
        $page->getByRole('button', ['name' => 'Import these feeds'])->click();

        $page->waitForURL(self::SITE . '/feeds');
        expect($page->getByRole('heading', ['name' => 'Import done']))->toBeVisible();
        expect($page->locator('[data-test="import-summary-public"]'))->toHaveText('1 feed followed in public');
        expect($page->locator('[data-test="import-summary-private"]'))->toHaveText('1 feed followed in private');
        // The action that the listener of the Mercure hub calls when its stream opens, apart from the poll of the page.
        static::assertNotEmpty(array_filter($requests, static fn(string $url): bool => str_ends_with(
            $url,
            '/_components/ImportProgress/writeEnough',
        )));
        static::assertCount(1, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        static::assertCount(1, FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        self::assertNoBrowserError($page);
    }
}
