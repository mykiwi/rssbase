<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeWeb;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

final class ArticlesTest extends WebTestCase
{
    use SignsInToRead;

    public function testArticlesShowsTheArticlesOfAllTheFeedsTheMostRecentFirst(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        self::follow(self::NEWS, title: null);
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [
            [
                'guid' => '1',
                'title' => 'Older post',
                'link' => 'https://blog.fake.test/1',
                'pubDate' => 'Mon, 23 Nov 2026 10:00:00 GMT',
                'description' => 'Some words',
            ],
        ]);
        FakeWeb::feed(self::NEWS, title: 'News', items: [
            [
                'guid' => '2',
                'title' => 'Latest news',
                'link' => 'https://news.fake.test/2',
                'pubDate' => 'Tue, 24 Nov 2026 10:00:00 GMT',
            ],
        ]);

        $this->signInAndFollow();

        self::assertRouteSame('feeds');
        $crawler = $this->client->getCrawler();
        static::assertSame(
            ['Latest news', 'Older post'],
            $crawler->filter('[data-test="article-title"]')->each(static fn($title): string => $title->text()),
        );
        static::assertSame(
            ['News', 'The Blog'],
            $crawler->filter('[data-test="article-feed"]')->each(static fn($feed): string => $feed->text()),
        );
        $older = $crawler->filter('[data-test="article"]')->eq(1);
        static::assertSame('2026-11-23T10:00:00Z', $older->filter('time')->attr('datetime'));
        static::assertSame('1 min read', $older->filter('[data-test="article-reading-time"]')->text());
        static::assertSame('/1', $older->filter('[data-test="article-path"]')->text());
        static::assertSame('https://blog.fake.test', $older->filter('[data-test="article-site"]')->attr('title'));
        $original = $older->filter('[data-test="article-original"]');
        static::assertSame('https://blog.fake.test/1', $original->attr('href'));
        static::assertSame('_blank', $original->attr('target'));
        static::assertCount(
            0,
            $crawler->filter('[data-test="article"]')->eq(0)->filter('[data-test="article-reading-time"]'),
        );
    }

    public function testAnArticleOnAnotherSiteThanItsFeedNamesThatSiteWithItsIcon(): void
    {
        $siteIcons = static::getContainer()->get('cache.site_icons');
        static::assertInstanceOf(CacheItemPoolInterface::class, $siteIcons);
        $siteIcons->clear();
        self::follow(self::BLOG, title: 'Bookmarks');
        FakeWeb::feed(self::BLOG, title: 'Bookmarks', items: [
            ['guid' => '1', 'title' => 'A post', 'link' => 'https://www.elsewhere.fake.test/a/post'],
            ['guid' => '2', 'title' => 'A home', 'link' => 'https://quiet.fake.test/'],
            ['guid' => '3', 'title' => 'About', 'link' => 'https://www.blog.fake.test/about'],
        ]);
        FakeAtProtoNetwork::publish(
            'https://www.elsewhere.fake.test/',
            body: '<!doctype html><link rel="icon" href="/static/icon.svg">',
            contentType: 'text/html',
        );

        $this->signInAndFollow();

        $lines = $this->client->getCrawler()->filter('[data-test="article"]');
        static::assertSame(
            ['elsewhere.fake.test/a/post', 'quiet.fake.test', '/about'],
            $lines->filter('[data-test="article-path"]')->each(static fn($path): string => $path->text()),
        );
        static::assertSame(
            [
                'https://www.elsewhere.fake.test/static/icon.svg',
                'https://quiet.fake.test/favicon.ico',
                'https://blog.fake.test/favicon.ico',
            ],
            $lines
                ->filter('[data-test="article-site"] img')
                ->each(
                    static fn($icon): string => Request::create((string) $icon->attr('src'))->query->getString('url'),
                ),
        );
    }

    public function testAnAccountWithoutFeedsIsInvitedToSubscribe(): void
    {
        $this->signInAndFollow();

        self::assertSelectorTextSame('[data-test="articles-empty"] h2', text: 'You don’t follow any feed yet');
        $this->client->clickLink('Subscribe to a feed');
        self::assertRouteSame('subscriptions');
    }

    public function testAnAccountWhoseFeedsHaveNoArticleYetWaitsForThem(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');

        $this->signInAndFollow();

        self::assertSelectorTextSame('[data-test="articles-waiting"] h2', text: 'Your articles are on their way');
    }

    public function testAnOpenedArticleLeavesArticlesUntilEverythingIsRead(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        self::addArticles(self::BLOG, count: 2, from: '2026-11-24 10:00:00');
        $this->signInAndFollow();

        $this->client->clickLink('Article 1');
        $this->client->request('GET', uri: '/feeds');

        static::assertSame(
            ['Article 0'],
            $this->client
                ->getCrawler()
                ->filter('[data-test="article-title"]')
                ->each(static fn($title): string => $title->text()),
        );

        $this->client->clickLink('Article 0');
        $this->client->request('GET', uri: '/feeds');

        self::assertSelectorTextSame('[data-test="articles-all-read"] h2', text: 'Everything is read');
    }

    public function testThePagesOfArticlesGoBackAndForth(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        self::addArticles(self::BLOG, count: 60, from: '2026-11-01 00:00:00');
        $this->signInAndFollow();
        self::assertSelectorCount(50, selector: '[data-test="article"]');
        self::assertSelectorNotExists('[data-test="newer"]');

        $this->client->clickLink('Older articles');

        self::assertSelectorCount(10, selector: '[data-test="article"]');
        self::assertSelectorTextSame('[data-test="article-title"]', text: 'Article 9');
        self::assertSelectorNotExists('[data-test="older"]');

        $this->client->clickLink('Newer');

        self::assertSelectorCount(50, selector: '[data-test="article"]');
        self::assertSelectorTextSame('[data-test="article-title"]', text: 'Article 59');
        self::assertSelectorNotExists('[data-test="newer"]');
    }

    public function testWhenTheAccountDoesNotAnswerTheArticlesOfTheLastVisitStay(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [['guid' => '1', 'title' => 'Kept']]);
        $this->signInAndFollow();
        FakeAtProtoNetwork::makeUnreachable('pds.fake.test');

        $this->client->request('GET', uri: '/feeds');

        self::assertSelectorTextContains(
            '[data-test="articles-unavailable"]',
            text: 'Your account doesn’t answer right now',
        );
        self::assertSelectorTextSame('[data-test="article-title"]', text: 'Kept');
    }

    public function testAnAccountWithoutTheWritePermissionReadsAsTheOthers(): void
    {
        FakeAuthorizationServer::grantOnly('atproto');
        self::follow(self::BLOG, title: 'The Blog');
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [['guid' => '1', 'title' => 'Readable']]);

        $this->signInAndFollow();

        self::assertSelectorTextSame('[data-test="article-title"]', text: 'Readable');
    }
}
