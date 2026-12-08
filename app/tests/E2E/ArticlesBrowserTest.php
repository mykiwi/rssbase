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
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

use function Playwright\Testing\expect;

final class ArticlesBrowserTest extends PlaywrightTestCase
{
    use BrowsesMyFeeds;
    use ClockSensitiveTrait;

    private const string FEED = 'https://blog.fake.test/feed.xml';

    /**
     * The hosts that a page of RssBase may make the browser contact: RssBase itself, the callback of the loopback
     * client, and the font that site.html.twig still loads from Bunny Fonts until AssetMapper serves it.
     */
    private const array OWN_HOSTS = ['rssbase.localhost', '127.0.0.1', 'fonts.bunny.net'];

    public function testAReaderSubscribesReadsAnArticleGoesToTheNextOneAndRefreshes(): void
    {
        $clock = self::mockTime(new \DateTimeImmutable('2026-11-25 12:00:00'));
        FakeAtProtoNetwork::publish(
            'https://blog.fake.test/images/cover.png',
            body: (string) base64_decode(FakeAtProtoNetwork::AVATAR_PNG, strict: true),
            contentType: 'image/png',
        );
        FakeWeb::feed(self::FEED, title: 'The Blog', site: 'https://blog.fake.test/', items: [
            [
                'guid' => '2',
                'title' => 'Second post',
                'link' => 'https://blog.fake.test/2',
                'pubDate' => 'Wed, 25 Nov 2026 10:00:00 GMT',
                'description' => '<p>The second one.</p>',
            ],
            [
                'guid' => '1',
                'title' => 'First post',
                'link' => 'https://blog.fake.test/1',
                'pubDate' => 'Tue, 24 Nov 2026 10:00:00 GMT',
                'description' => '<p>An image: <img src="/images/cover.png" alt="Cover"></p>',
            ],
        ]);
        // The browser runs at the time of the server, as the relative dates of the lists count from it.
        $this
            ->getPage()
            ->clock()
            ->install(['time' => $clock->now()->format(\DATE_ATOM)]);
        $page = $this->signIn();

        expect($page->locator('[data-test="articles-empty"]'))->toBeVisible();
        $page->getByRole('link', ['name' => 'Subscribe to a feed'])->click();
        $page->waitForURL(self::SITE . '/subscriptions');
        self::subscribe($page, address: 'blog.fake.test/feed.xml');
        $page->getByRole('link', ['name' => 'Articles', 'exact' => true])->click();
        $page->waitForURL(self::SITE . '/feeds');

        expect($page->locator('[data-test="article-title"]'))->toHaveCount(2);
        expect($page->locator('[data-test="article-title"]')->first())->toHaveText('Second post');
        expect($page->locator('[data-test="article-date"]')->first())->toHaveText('2 hours ago');
        self::assertNoBarInALink($page);

        // A render of the list writes the exact date of the server again: the date that the browser writes follows it.
        $star = $page->getByRole('button', ['name' => 'Favorite: Second post']);
        $star->click();
        expect($star)->toHaveAttribute('aria-pressed', 'true');
        expect($page->locator('[data-test="article-date"]')->first())->toHaveText('2 hours ago');

        $page->getByRole('link', ['name' => 'First post', 'exact' => true])->click();
        expect($page->locator('h1'))->toHaveText('First post');
        self::assertNoBarInALink($page);
        expect($page->getByRole('img', ['name' => 'Cover']))->toBeVisible();
        static::assertTrue($page->getByRole('img', ['name' => 'Cover'])->evaluate(
            '(image) => image.complete && image.naturalWidth > 0',
        ));

        $page->getByRole('link', ['name' => 'Previous: Second post'])->click();
        expect($page->locator('h1'))->toHaveText('Second post');

        FakeWeb::feed(self::FEED, title: 'The Blog', site: 'https://blog.fake.test/', items: [
            [
                'guid' => '3',
                'title' => 'Fresh post',
                'link' => 'https://blog.fake.test/3',
                'pubDate' => 'Wed, 25 Nov 2026 12:03:00 GMT',
            ],
            ['guid' => '2', 'title' => 'Second post', 'pubDate' => 'Wed, 25 Nov 2026 10:00:00 GMT'],
        ]);
        $clock->sleep(301);
        $page->getByRole('link', ['name' => 'Articles', 'exact' => true])->click();
        $page->getByRole('button', ['name' => 'Refresh'])->click();

        expect($page->locator('[data-test="article-title"]')->first())->toHaveText('Fresh post');
        self::assertOnlyRssBaseWasContacted($page);
        self::assertNoBrowserError($page);
    }

    public function testTheArticlesThatARefreshBringsShowAtTheNextOpeningOfTheList(): void
    {
        $clock = self::mockTime(new \DateTimeImmutable('2026-11-25 12:00:00'));
        FakeWeb::feed(self::FEED, title: 'The Blog', items: [
            ['guid' => '1', 'title' => 'First post', 'pubDate' => 'Wed, 25 Nov 2026 10:00:00 GMT'],
        ]);
        self::follow(key: 'blog', title: 'The Blog', createdAt: '2026-11-01T10:00:00.000Z');
        $page = $this->signIn();
        $titles = $page->locator('[data-test="article-title"]');
        expect($titles)->toHaveCount(1);
        FakeWeb::feed(self::FEED, title: 'The Blog', items: [
            ['guid' => '2', 'title' => 'Fresh post', 'pubDate' => 'Wed, 25 Nov 2026 12:03:00 GMT'],
            ['guid' => '1', 'title' => 'First post', 'pubDate' => 'Wed, 25 Nov 2026 10:00:00 GMT'],
        ]);
        $clock->sleep(301);

        $page->getByRole('button', ['name' => 'Refresh'])->click();

        // The count of the header counts the new article, and the list stays as it was.
        expect($page->locator('[data-test="unread-count"]'))->toContainText('2');
        expect($titles)->toHaveCount(1);
        expect($titles->first())->toHaveText('First post');

        $page->getByRole('link', ['name' => 'Articles', 'exact' => false])->first()->click();

        expect($titles)->toHaveCount(2);
        expect($titles->first())->toHaveText('Fresh post');
        self::assertNoBrowserError($page);
    }

    public function testTheListsAndAnArticleFitTheScreenOfAPhone(): void
    {
        FakeWeb::feed(self::FEED, title: 'A blog with a long name that a phone has to cut somewhere', items: [
            [
                'guid' => '1',
                'title' => str_repeat('A title that goes on ', times: 6),
                'link' => 'https://blog.fake.test/1',
                'description' =>
                    '<pre>'
                        . str_repeat('code ', times: 80)
                        . '</pre><table><tr>'
                        . str_repeat('<td>cell</td>', times: 20)
                        . '</tr></table>',
            ],
        ]);
        $page = $this->signIn();
        $page->setViewportSize(width: 390, height: 844);
        self::openSubscriptions($page);
        self::subscribe($page, address: 'blog.fake.test/feed.xml');

        foreach (['/feeds', '/subscriptions'] as $path) {
            $page->goto(self::SITE . $path);
            self::assertNoHorizontalScroll($page);
        }

        $page->goto(self::SITE . '/feeds');
        $page->locator('[data-test="article-title"]')->first()->click();
        expect($page->locator('[data-test="article-content"]'))->toBeVisible();
        self::assertNoHorizontalScroll($page);
        self::assertNoBrowserError($page);
    }

    public function testTheCategoriesThatTheBarScrollsOutOfViewDoNotWidenThePage(): void
    {
        foreach (['Technology', 'Politics', 'Cooking', 'Music', 'Travel', 'Cinema'] as $category) {
            $feed = 'https://' . strtolower($category) . '.fake.test/feed.xml';
            FakeWeb::feed($feed, title: $category, items: [
                ['guid' => '1', 'title' => "A post about {$category}", 'link' => "{$feed}/1"],
            ]);
            $key = (FeedAddress::tryFrom($feed) ?? throw new \LogicException())->recordKey();
            FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $key, [
                'feedUrl' => $feed,
                'tags' => [$category],
                'createdAt' => '2026-11-20T10:00:00.000Z',
            ]);
        }
        $page = $this->signIn();
        $page->setViewportSize(width: 390, height: 844);

        $page->goto(self::SITE . '/feeds');

        expect($page->locator('[data-test="category-unread"]'))->toHaveCount(6);
        self::assertNoHorizontalScroll($page);
    }

    /**
     * The bar between the facts of a meta line stays out of their links: it is neither clickable nor underlined.
     */
    private static function assertNoBarInALink(PageInterface $page): void
    {
        static::assertGreaterThan(0, $page->locator('.meta-line a')->count());
        static::assertSame([], $page->evaluate("() => [...document.querySelectorAll('.meta-line a')]
                .map((link) => getComputedStyle(link, '::after').content)
                .filter((bar) => bar !== 'none')"));
    }

    private static function assertNoHorizontalScroll(PageInterface $page): void
    {
        static::assertTrue($page->evaluate('() => document.documentElement.scrollWidth <= window.innerWidth'));
    }

    private static function assertOnlyRssBaseWasContacted(PageInterface $page): void
    {
        $hosts = array_unique(array_map(
            static fn($request): string => (string) parse_url($request->url(), \PHP_URL_HOST),
            $page->requests(),
        ));

        static::assertSame([], array_values(array_diff($hosts, self::OWN_HOSTS)));
    }
}
