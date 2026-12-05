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

    public function testALineOpensTheOriginalThroughRssBaseItsCheckMarksItAsReadAndItsStarKeepsIt(): void
    {
        self::follow(key: 'blog', title: 'Blog', createdAt: '2026-11-01T10:00:00.000Z');
        FakeWeb::feed('https://blog.fake.test/feed.xml', title: 'Blog', items: [
            [
                'guid' => '3',
                'title' => 'Third post',
                'link' => 'https://blog.fake.test/3',
                'pubDate' => 'Thu, 26 Nov 2026 10:00:00 GMT',
            ],
            [
                'guid' => '2',
                'title' => 'Second post',
                'link' => 'https://blog.fake.test/2',
                'pubDate' => 'Wed, 25 Nov 2026 10:00:00 GMT',
            ],
            [
                'guid' => '1',
                'title' => 'First post',
                'link' => 'https://blog.fake.test/1',
                'pubDate' => 'Tue, 24 Nov 2026 10:00:00 GMT',
            ],
        ]);
        $page = $this->signIn();
        $third = $page->getByRole('link', ['name' => '/3 (on its site, in a new tab)']);
        $second = $page->getByRole('link', ['name' => '/2 (on its site, in a new tab)']);
        expect($third)->toHaveAttribute('href', 'https://blog.fake.test/3');

        $third->click();
        $second->click(['button' => 'middle']);

        static::assertSame(
            [self::originalOf($page, title: 'Second post'), self::originalOf($page, title: 'Third post')],
            self::firstAddressesOfNewTabs($page, count: 2),
        );
        expect($third)->toHaveAttribute('href', 'https://blog.fake.test/3');
        expect($second)->toHaveAttribute('href', 'https://blog.fake.test/2');
        self::expectBadge($page, count: '3');

        $page->getByRole('button', ['name' => 'Mark “First post” as read'])->click();

        expect($page->locator('[data-test="marked"]'))->toContainText('1 article marked as read.');
        expect($page->locator('[data-test="article-title"]'))->toHaveCount(2);
        expect($page->getByRole('link', ['name' => 'First post', 'exact' => true]))->toHaveCount(0);
        self::expectBadge($page, count: '2');

        $page->getByRole('button', ['name' => 'Undo'])->click();

        expect($page->getByRole('button', ['name' => 'Mark “First post” as read']))->toBeFocused();
        self::expectBadge($page, count: '3');

        $star = $page->getByRole('button', ['name' => 'Favorite: Third post']);
        $star->click();

        expect($star)->toHaveAttribute('aria-pressed', 'true');
        $page->getByRole('link', ['name' => 'Favorites', 'exact' => true])->click();
        $page->waitForURL(self::SITE . '/favorites');
        expect($page->locator('[data-test="article-title"]'))->toHaveText('Third post');
        self::assertNoBrowserError($page);
    }

    /**
     * The address of RssBase that opens the original of the article, which marks it as read.
     */
    private static function originalOf(PageInterface $page, string $title): string
    {
        return (
            self::SITE
            . (string) $page->getByRole('link', ['name' => $title, 'exact' => true])->getAttribute('href')
            . '/original'
        );
    }

    /**
     * The first address that each tab opened by the page asked for, sorted. The test kernel serves the page of the
     * test only: a new tab stops after its first request. The client learns of a new tab with its next command.
     *
     * @return list<string>
     */
    private static function firstAddressesOfNewTabs(PageInterface $page, int $count): array
    {
        $deadline = microtime(true) + 10.0;
        do {
            $addresses = [];
            foreach ($page->context()->pages() as $tab) {
                $first = $tab->requests()[0] ?? null;
                if (null !== $first && $tab->url() !== $page->url()) {
                    $addresses[] = $first->url();
                }
            }

            if (\count($addresses) >= $count || microtime(true) > $deadline) {
                sort($addresses);

                return $addresses;
            }

            usleep(100_000);
        } while (true);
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
