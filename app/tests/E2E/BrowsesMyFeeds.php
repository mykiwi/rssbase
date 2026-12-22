<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeProviderRoute;
use App\Tests\Fake\FakeRepository;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Playwright\Page\PageInterface;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

/**
 * Alice, or another account, signs in through the fake provider and lands on "Articles", in a browser.
 *
 * @require-extends PlaywrightTestCase
 */
trait BrowsesMyFeeds
{
    use ResetsRateLimiters;
    use ResetsTheReading;

    /** Browsers refuse a cookie for "localhost": the languages share a session on a domain of two labels. */
    private const string SITE = 'http://rssbase.localhost';

    protected function setUp(): void
    {
        parent::setUp();
        FakeAtProtoNetwork::reset();
        // 127.0.0.1 receives the callback of the loopback client.
        static::getPlaywrightClient()->setInterceptedHosts(['rssbase.localhost', '127.0.0.1']);
        // After the client, which boots the kernel that serves the browser.
        self::resetRateLimiters();
        self::resetTheReading();
    }

    private function signIn(string $handle = FakeAtProtoNetwork::ALICE): PageInterface
    {
        $page = $this->getPage();
        $page->context()->route('https://*.fake.test/**', new FakeProviderRoute());
        $page->goto(self::SITE . '/login');
        $page->getByLabel('Handle')->fill($handle);
        $page->getByRole('button', ['name' => 'Continue'])->click();
        $page->getByRole('button', ['name' => 'Yes, continue'])->click();
        $page->waitForURL('https://auth.fake.test/oauth/authorize**');
        $page->getByRole('link', ['name' => 'Approve'])->click();
        $page->waitForURL(self::SITE . '/feeds');

        return $page;
    }

    /**
     * A subscription that Alice already has, as another device of hers wrote it.
     */
    private static function follow(string $key, string $title, string $createdAt): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $key, [
            'feedUrl' => "https://{$key}.fake.test/feed.xml",
            'title' => $title,
            'createdAt' => $createdAt,
        ]);
    }

    private static function openSubscriptions(PageInterface $page): void
    {
        $page->getByRole('link', ['name' => 'Subscriptions'])->click();
        $page->waitForURL(self::SITE . '/subscriptions');
    }

    private static function subscribe(PageInterface $page, string $address): void
    {
        $page->getByLabel('Address of a site or of a feed')->fill($address);
        $page->getByRole('button', ['name' => 'Subscribe', 'exact' => true])->click();
        $page->waitForURL(self::SITE . '/subscriptions');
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
