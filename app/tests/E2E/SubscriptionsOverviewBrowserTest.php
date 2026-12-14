<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Tests\Fake\FakeWeb;
use Playwright\Page\PageInterface;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

/**
 * "Overview" of "Subscriptions" renders its chart when it opens, and not before: its query reads 30 days of articles.
 */
final class SubscriptionsOverviewBrowserTest extends PlaywrightTestCase
{
    use BrowsesMyFeeds;

    public function testTheChartLoadsWhenOverviewOpensAndNotBefore(): void
    {
        self::follow('blog', 'The Blog', '2026-11-01T10:00:00.000Z');
        FakeWeb::feed('https://blog.fake.test/feed.xml', title: 'The Blog', items: [
            self::item('First', '-2 days'),
            self::item('Second', '-1 day'),
        ]);
        $page = $this->signIn();
        self::openSubscriptions($page);
        expect($page->locator('[data-test="totals-received"]'))->toHaveText('2 articles received in 30 days');
        $page->waitForLoadState('networkidle');
        static::assertSame([], self::overviewRenders($page));
        expect($page->locator('[data-test="overview-loading"]'))->toBeHidden();

        $page->getByText('Overview', ['exact' => true])->click();

        expect($page->locator('[data-test="overview-read"]'))->toHaveText('0 read of 2');
        expect($page->getByRole('link', ['name' => 'The Blog'])->first())->toBeVisible();
        static::assertCount(1, self::overviewRenders($page));
        self::assertNoBrowserError($page);
    }

    /**
     * @return list<string> the addresses of the renders of the chart that the page asked for
     */
    private static function overviewRenders(PageInterface $page): array
    {
        return array_values(array_filter(
            array_map(static fn($request): string => $request->url(), $page->requests()),
            static fn(string $url): bool => str_contains($url, '/_components/FeedsOverview'),
        ));
    }

    /**
     * @return array<string, string>
     */
    private static function item(string $title, string $ago): array
    {
        return [
            'guid' => $title,
            'title' => $title,
            'link' => 'https://blog.fake.test/' . strtolower($title),
            'pubDate' => new \DateTimeImmutable($ago)->format(\DATE_RSS),
        ];
    }
}
