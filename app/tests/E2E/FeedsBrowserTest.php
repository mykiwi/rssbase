<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeProviderRoute;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSkyreader;
use App\Tests\Fake\FakeWeb;
use Playwright\Page\PageInterface;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

final class FeedsBrowserTest extends PlaywrightTestCase
{
    /** Browsers refuse a cookie for "localhost": the languages share a session on a domain of two labels. */
    private const string SITE = 'http://rssbase.localhost';

    protected function setUp(): void
    {
        parent::setUp();
        FakeAtProtoNetwork::reset();
        // 127.0.0.1 receives the callback of the loopback client.
        static::getPlaywrightClient()->setInterceptedHosts(['rssbase.localhost', '127.0.0.1']);
    }

    public function testAUserSubscribesUnsubscribesAndPutsTheFeedBackAtItsPlace(): void
    {
        FakeWeb::rssFeed('https://first.fake.test/feed.xml', title: 'First', site: 'https://first.fake.test/');
        FakeWeb::page('https://second.fake.test/', feeds: ['Posts' => '/feed.xml']);
        FakeWeb::rssFeed('https://second.fake.test/feed.xml', title: 'Second', site: 'https://second.fake.test/');
        $page = $this->signIn();

        self::subscribe($page, address: 'first.fake.test/feed.xml');
        self::subscribe($page, address: 'https://second.fake.test/');
        self::assertTitles($page, ['Second', 'First']);

        $page->getByRole('button', ['name' => 'Unsubscribe from Second'])->click();

        expect($page->locator('[data-test="unsubscribed"]'))->toContainText('Unsubscribed from Second');
        self::assertTitles($page, ['First']);
        // The next step of a keyboard user.
        expect($page->getByRole('button', ['name' => 'Undo']))->toBeFocused();
        static::assertCount(1, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));

        $page->getByRole('button', ['name' => 'Undo'])->click();

        self::assertTitles($page, ['Second', 'First']);
        expect($page->locator('[data-test="unsubscribed"]'))->toHaveCount(0);
        static::assertCount(2, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        self::assertNoBrowserError($page);
    }

    public function testTheTimeToUndoEndsAfterADelayOnceTheMessageIsLeft(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, key: 'first', value: [
            'feedUrl' => 'https://first.fake.test/feed.xml',
            'title' => 'First',
            'createdAt' => '2026-11-01T10:00:00.000Z',
        ]);
        $page = $this->signIn();

        $page->getByRole('button', ['name' => 'Unsubscribe from First'])->click();
        $message = $page->locator('[data-test="unsubscribed"]');
        expect($message)->toBeVisible();
        // The delay waits while the focus is on the message.
        $page->locator('h1')->click();

        expect($message)->withTimeout(15_000)->toHaveCount(0);
        expect($page->locator('[data-test="feeds-empty"]'))->toBeVisible();
        self::assertNoBrowserError($page);
    }

    public function testTheFeedsOfSkyreaderAreInMyFeedsAfterTheLoginOfANewAccount(): void
    {
        FakeSkyreader::follow(['https://a.example/feed' => null, 'https://b.example/feed' => 'atproto.shares']);

        $page = $this->signIn();

        expect($page->locator('[data-test="feed-link"]'))->toHaveText('a.example/feed');
        // The page listened to the hub for the end of the import, which the kernel of the tests serves.
        expect($page->locator('[data-test="feeds"]'))
            ->toHaveAttribute('data-controller', value: 'import-listener live');
        self::assertNoBrowserError($page);
    }

    private function signIn(): PageInterface
    {
        $page = $this->getPage();
        $page->context()->route('https://*.fake.test/**', new FakeProviderRoute());
        $page->goto(self::SITE . '/login');
        $page->getByLabel('Handle')->fill(FakeAtProtoNetwork::ALICE);
        $page->getByRole('button', ['name' => 'Continue'])->click();
        $page->getByRole('button', ['name' => 'Yes, continue'])->click();
        $page->waitForURL('https://auth.fake.test/oauth/authorize**');
        $page->getByRole('link', ['name' => 'Approve'])->click();
        $page->waitForURL(self::SITE . '/feeds');

        return $page;
    }

    private static function subscribe(PageInterface $page, string $address): void
    {
        $page->getByLabel('Address of a site or of a feed')->fill($address);
        $page->getByRole('button', ['name' => 'Subscribe', 'exact' => true])->click();
        $page->waitForURL(self::SITE . '/feeds');
    }

    /**
     * @param list<string> $titles
     */
    private static function assertTitles(PageInterface $page, array $titles): void
    {
        $lines = $page->locator('[data-test="feed-title"]');
        expect($lines)->toHaveCount(\count($titles));

        foreach ($titles as $position => $title) {
            expect($lines->nth($position))->toHaveText($title);
        }
    }

    private static function assertNoBrowserError(PageInterface $page): void
    {
        $consoleErrors = array_filter(
            $page->consoleMessages(),
            static fn($message): bool => 'error' === $message->type(),
        );
        static::assertSame([], array_map(static fn($message): string => $message->text(), $consoleErrors));
        static::assertSame([], $page->pageErrors());
    }
}
