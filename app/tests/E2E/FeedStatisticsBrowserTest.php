<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeWeb;
use Playwright\Page\PageInterface;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

/**
 * The statistics of a feed in a browser, with the addresses of the articles of the real feed of Ars Technica.
 */
final class FeedStatisticsBrowserTest extends PlaywrightTestCase
{
    use BrowsesMyFeeds;

    private const string ARS_TECHNICA = 'https://feeds.arstechnica.com/arstechnica/index';

    public function testStatisticsStayOpenWhileTheListActsAndTheArrowsGoFromDayToDay(): void
    {
        $page = $this->openArsTechnica();
        $statistics = $page->locator('[data-test="statistics"]');
        $page->getByText('Statistics', ['exact' => true])->click();
        expect($page->locator('[data-test="activity-grid"]'))->toBeVisible();

        $page->getByRole('button', [
            'name' => 'Favorite: Tidal is kicking AI music off its streaming service',
        ])->click();

        expect($page->getByRole('button', ['name' => 'Favorite: Tidal is kicking AI music off its streaming service']))
            ->toHaveAttribute('aria-pressed', 'true');
        expect($statistics)->toHaveAttribute('open', '');

        // The focus scrolls the page: under a mouse left on the star, the grid would write the day under the pointer.
        $page->mouse()->move(x: 0, y: 0);
        // The years of the feed come before the grid.
        $page->getByRole('button', ['name' => self::day(-400, 'Y'), 'exact' => true])->focus();
        $page->keyboard()->press('Tab');
        self::expectFocusOn($page, 0);
        expect($page->locator('[data-test="activity-line"]'))->toHaveText('2 articles on ' . self::day(0, 'M j, Y'));

        $page->keyboard()->press('ArrowLeft');
        self::expectFocusOn($page, -7);
        $page->keyboard()->press('ArrowUp');
        self::expectFocusOn($page, -8);
        expect($page->locator('[data-test="activity-line"]'))->toHaveText('No articles on ' . self::day(-8, 'M j, Y'));
        $page->keyboard()->press('End');
        self::expectFocusOn($page, 0);
        $page->keyboard()->press('Home');
        expect($page->locator(
            '[data-test="activity-grid"] td[data-date="' . new \DateTimeImmutable('tomorrow', new \DateTimeZone('UTC'))
                ->modify('-1 year')
                ->format('Y-m-d') . '"]',
        ))->toBeFocused();
        // The day that the keyboard left is out of the tab order: a single day of the grid takes the focus.
        expect($page->locator('[data-test="activity-grid"] td[tabindex="0"]'))->toHaveCount(1);

        $page->locator('[data-test="activity-grid"] td[data-date="' . self::day(-1) . '"]')->hover();

        expect($page->locator('[data-test="activity-line"]'))->toHaveText('3 articles on ' . self::day(-1, 'M j, Y'));
        self::assertNoBrowserError($page);
    }

    public function testAfterTheChoiceOfAYearASingleDayOfThatYearTakesTheFocus(): void
    {
        $page = $this->openArsTechnica();
        $year = self::day(-400, 'Y');
        $page->getByText('Statistics', ['exact' => true])->click();
        $page->locator('[data-test="activity-grid"] td[data-date="' . self::day(0) . '"]')->focus();
        $page->keyboard()->press('ArrowLeft');
        $page->keyboard()->press('ArrowUp');

        $page->getByRole('button', ['name' => $year, 'exact' => true])->click();

        expect($page->locator('[aria-pressed="true"]'))->toHaveText($year);
        $tabStop = $page->locator('[data-test="activity-grid"] td[tabindex="0"]');
        expect($tabStop)->toHaveCount(1);
        expect($tabStop)->toHaveAttribute('data-date', "{$year}-12-31");
        expect($page->locator('[data-test="activity-line"]'))->toHaveText("No articles on Dec 31, {$year}");
        $tabStop->focus();
        $page->keyboard()->press('ArrowLeft');
        expect($page->locator('[data-test="activity-grid"] td[data-date="' . $year . '-12-24"]'))->toBeFocused();
        self::assertNoBrowserError($page);
    }

    public function testTabGoesFromTheCalendarToTheReadingsWhoseArrowsLeaveTheCalendarAsItIs(): void
    {
        $page = $this->openArsTechnica();
        $page->getByText('Statistics', ['exact' => true])->click();
        $page->locator('[data-test="activity-grid"] td[tabindex="0"]')->focus();

        $page->keyboard()->press('Tab');

        self::expectFocusOn($page, 0, grid: 'readings-grid');
        expect($page->locator('[data-test="readings-line"]'))->toHaveText(self::day(0, 'M j, Y') . ': read');

        $page->keyboard()->press('ArrowLeft');

        self::expectFocusOn($page, -7, grid: 'readings-grid');
        expect($page->locator('[data-test="readings-line"]'))
            ->toHaveText(self::day(-7, 'M j, Y') . ': before the history');
        // The day before the history that has the focus shows the ring of the focus, not the outline of its state.
        static::assertSame('2px', $page->evaluate('() => getComputedStyle(document.activeElement).outlineWidth'));
        expect($page->locator('[data-test="readings-grid"] td[tabindex="0"]'))->toHaveCount(1);
        expect($page->locator('[data-test="activity-grid"] td[tabindex="0"]'))
            ->toHaveAttribute('data-date', self::day(0));
        expect($page->locator('[data-test="activity-line"]'))->toHaveText('2 articles on ' . self::day(0, 'M j, Y'));
        self::assertNoBrowserError($page);
    }

    public function testOnAPhoneOnlyTheCalendarScrollsAndItOpensOnTheRecentWeeks(): void
    {
        $page = $this->openArsTechnica();
        $page->setViewportSize(width: 390, height: 844);
        $page->getByText('Statistics', ['exact' => true])->click();
        $today = $page->locator('[data-test="activity-grid"] td[data-date="' . self::day(0) . '"]');
        expect($today)->toBeVisible();

        /** @var array{page: int, scroller: int, visible: int, right: float} $widths */
        $widths = $page->evaluate(<<<'JS'
            () => {
                const scroller = document.querySelector('[data-test="activity-scroller"]');
                const today = scroller.querySelector('td[tabindex="0"]').getBoundingClientRect();

                return {
                    page: document.documentElement.scrollWidth,
                    scroller: scroller.scrollWidth,
                    visible: scroller.clientWidth,
                    right: scroller.getBoundingClientRect().right - today.right,
                };
            }
            JS);

        static::assertLessThanOrEqual(390, $widths['page']);
        static::assertGreaterThan($widths['visible'], $widths['scroller']);
        static::assertGreaterThanOrEqual(0, $widths['right']);
        self::assertNoBrowserError($page);
    }

    /**
     * Alice follows Ars Technica, whose reading at her sign-in brings articles of today, yesterday, 10 days ago, and
     * 400 days ago: the calendar proposes the year of that one.
     */
    private function openArsTechnica(): PageInterface
    {
        $key = (FeedAddress::tryFrom(self::ARS_TECHNICA) ?? throw new \LogicException())->recordKey();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $key, [
            'feedUrl' => self::ARS_TECHNICA,
            'title' => 'Ars Technica',
            'createdAt' => '2026-11-01T10:00:00.000Z',
        ]);
        FakeWeb::feed(self::ARS_TECHNICA, title: 'Ars Technica', site: 'https://arstechnica.com/', items: [
            self::item(0, 'gadgets', 'Tidal is kicking AI music off its streaming service'),
            self::item(0, 'space', 'SpaceX and Tesla abandon merger'),
            self::item(-1, 'culture', 'Here is the Beyond the Spider-Verse trailer'),
            self::item(-1, 'gaming', 'Steam canceled Next Fest leaves indie developers scrambling'),
            self::item(-1, 'tech-policy', 'California to chatbot-weary customers: you can demand a human agent'),
            self::item(-10, 'tech-policy', 'TikTok pushed self-harm videos to fake teen accounts'),
            self::item(-400, 'science', 'A look back at a year of science'),
        ]);
        $page = $this->signIn();
        $page->goto(self::SITE . '/feeds/' . $key);
        expect($page->locator('[data-test="statistics-summary"]'))->toContainText('7 articles');

        return $page;
    }

    /**
     * @return array<string, string>
     */
    private static function item(int $day, string $section, string $title): array
    {
        $slug = strtolower((string) preg_replace('/\W+/', replacement: '-', subject: $title));
        $link = "https://arstechnica.com/{$section}/" . self::day($day, 'Y/m') . "/{$slug}/";

        return ['guid' => $link, 'title' => $title, 'link' => $link, 'pubDate' => self::day($day, \DATE_RSS)];
    }

    /**
     * A day from today in UTC, at the time of its first minute: the days of the calendar are days in UTC.
     */
    private static function day(int $offset, string $format = 'Y-m-d'): string
    {
        return new \DateTimeImmutable("today {$offset} days 00:01", new \DateTimeZone('UTC'))->format($format);
    }

    private static function expectFocusOn(PageInterface $page, int $offset, string $grid = 'activity-grid'): void
    {
        expect($page->locator("[data-test=\"{$grid}\"] td[data-date=\"" . self::day($offset) . '"]'))->toBeFocused();
    }
}
