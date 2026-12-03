<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Tests\Fake\FakeWeb;
use Playwright\Page\PageInterface;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

/**
 * Marking a page as read, its "Undo", the badge of "Articles" that follows without a reload, and the history.
 */
final class ReadStateBrowserTest extends PlaywrightTestCase
{
    use BrowsesMyFeeds;

    public function testAReaderMarksAPageUndoesItReadsAnArticleAndMarksItUnreadAgain(): void
    {
        self::follow(key: 'blog', title: 'Blog', createdAt: '2026-11-01T10:00:00.000Z');
        FakeWeb::feed('https://blog.fake.test/feed.xml', title: 'Blog', items: [
            ['guid' => '2', 'title' => 'Second post', 'pubDate' => 'Wed, 25 Nov 2026 10:00:00 GMT'],
            ['guid' => '1', 'title' => 'First post', 'pubDate' => 'Tue, 24 Nov 2026 10:00:00 GMT'],
        ]);
        $page = $this->signIn();
        $titles = $page->locator('[data-test="article-title"]');
        expect($titles)->toHaveCount(2);
        self::expectBadge($page, count: '2');
        expect($page->getByRole('link', ['name' => 'Articles 2 unread articles', 'exact' => true]))->toBeVisible();

        $page->getByRole('button', ['name' => 'Mark this page as read'])->click();

        expect($page->locator('[data-test="articles-all-read"]'))->toBeVisible();
        expect($page->locator('[data-test="marked"]'))->toContainText('2 articles marked as read.');
        self::expectBadge($page, count: null);

        $page->getByRole('button', ['name' => 'Undo'])->click();

        expect($titles)->toHaveCount(2);
        self::expectBadge($page, count: '2');

        $page->getByRole('link', ['name' => 'First post'])->click();
        $page->waitForURL(self::SITE . '/articles/**');
        $page->getByRole('link', ['name' => 'History'])->click();
        $page->waitForURL(self::SITE . '/history');
        expect($titles)->toHaveCount(1);
        expect($titles)->toHaveText('First post');
        self::expectBadge($page, count: '1');

        $page->getByRole('link', ['name' => 'First post'])->click();
        $page->waitForURL(self::SITE . '/articles/**');
        $page->getByRole('button', ['name' => 'Mark as unread'])->click();

        expect($page->locator('[data-test="marked-unread"]'))->toBeVisible();
        self::expectBadge($page, count: '2');
        $page->locator('[data-test="to-history"]')->click();
        expect($page->locator('[data-test="history-empty"]'))->toBeVisible();
        self::assertNoBrowserError($page);
    }

    /**
     * @param ?string $count null when the badge shows nothing
     */
    private static function expectBadge(PageInterface $page, ?string $count): void
    {
        $badge = $page->locator('[data-test="to-articles"] [data-test="unread-count"] [aria-hidden="true"]');
        if (null === $count) {
            expect($badge)->toHaveCount(0);

            return;
        }

        expect($badge)->toHaveText($count);
    }
}
