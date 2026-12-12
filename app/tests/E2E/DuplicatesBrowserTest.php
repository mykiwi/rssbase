<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Tests\Fake\FakeWeb;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

/**
 * A post that the blog publishes and that a news site links to shows on one line, whose page names the other source,
 * and reading it reads it on the page of each feed.
 */
final class DuplicatesBrowserTest extends PlaywrightTestCase
{
    use BrowsesMyFeeds;

    public function testTheLineOfAnArticleOfTwoFeedsLeadsToItsSourcesAndItsReadingReadsBoth(): void
    {
        self::follow(key: 'blog', title: 'Blog', createdAt: '2026-11-01T10:00:00.000Z');
        self::follow(key: 'news', title: 'News', createdAt: '2026-11-01T10:00:00.000Z');
        FakeWeb::feed('https://blog.fake.test/feed.xml', title: 'Blog', items: [
            [
                'guid' => 'post',
                'title' => 'A post',
                'link' => 'https://blog.fake.test/post?utm_source=rss',
                'pubDate' => 'Tue, 24 Nov 2026 10:00:00 GMT',
            ],
        ]);
        FakeWeb::feed('https://news.fake.test/feed.xml', title: 'News', site: 'https://news.fake.test/', items: [
            [
                'guid' => 'hn',
                'title' => 'A post on the news',
                'link' => 'http://blog.fake.test/post',
                'pubDate' => 'Wed, 25 Nov 2026 10:00:00 GMT',
            ],
        ]);

        $page = $this->signIn();
        $line = $page->locator('[data-test="article"]');
        expect($line)->toHaveCount(1);
        expect($line->locator('[data-test="article-feed"]'))->toHaveText('Blog');
        expect($line->locator('[data-test="article-sources"]'))->toHaveText('+1 source');

        $page->getByRole('link', ['name' => 'A post', 'exact' => true])->click();
        $page->waitForURL(self::SITE . '/articles/**');
        expect($page->getByRole('heading', ['name' => 'Other source']))->toBeVisible();
        expect($page->locator('[data-test="article-source-feed"]'))->toHaveText('News');

        $page->locator('[data-test="article-source-feed"]')->click();
        $page->waitForURL(self::SITE . '/feeds/**');
        expect($page->locator('[data-test="article"]'))->toHaveAttribute('data-state', 'read');
        expect($page->locator('[data-test="article-sources"]'))->toHaveCount(0);
        $page->getByRole('link', ['name' => 'Subscriptions'])->click();
        $page->waitForURL(self::SITE . '/subscriptions');
        expect($page->locator('[data-test="feed-unread"]'))->toHaveCount(0);
        self::assertNoBrowserError($page);
    }
}
