<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSentryTransport;
use App\Tests\Fake\FakeWeb;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ArticleTest extends WebTestCase
{
    use SignsInToRead;

    public function testThePageOfAnArticleShowsItsContentCleaned(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [[
            'guid' => '1',
            'title' => 'A post',
            'link' => 'https://blog.fake.test/posts/1',
            'pubDate' => 'Tue, 24 Nov 2026 10:00:00 GMT',
            'author' => 'Ada',
            'description' => '<p>Hello <a href="/about">there</a>.</p><script>alert(1)</script>',
        ]]);
        $this->signInAndFollow();

        $this->client->clickLink('A post');

        self::assertRouteSame('article_show');
        self::assertSelectorTextSame('h1', text: 'A post');
        self::assertSelectorTextSame('[data-test="article-feed"]', text: 'The Blog');
        self::assertSelectorTextSame('[data-test="article-author"]', text: 'By Ada');
        self::assertSelectorTextSame('[data-test="article-reading-time"]', text: '1 min read');
        static::assertStringEndsWith('/original', $this->attributeOf(
            '[data-test="article-original"]',
            attribute: 'href',
        ));
        static::assertStringContainsString('_blank', $this->attributeOf(
            '[data-test="article-original"]',
            attribute: 'target',
        ));
        $content = $this->client->getCrawler()->filter('[data-test="article-content"]');
        static::assertSame(
            '<p>Hello <a href="https://blog.fake.test/about" target="_blank" rel="noopener noreferrer">there</a>.</p>',
            trim($content->html()),
        );
    }

    public function testPreviousAndNextFollowTheListThatTheReaderComesFrom(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        self::follow(self::NEWS, title: 'News');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        FakeAtProtoNetwork::makeUnreachable('news.fake.test');
        self::addArticles(self::BLOG, count: 2, from: '2026-11-24 10:00:00', prefix: 'Blog');
        self::addArticles(self::NEWS, count: 2, from: '2026-11-24 10:30:00', prefix: 'News');
        $this->signInAndFollow();

        // Articles: News 1, Blog 1, News 0, Blog 0.
        $this->client->clickLink('Blog 1');
        static::assertStringContainsString('News 1', $this->attributeOf(
            '[data-test="previous"]',
            attribute: 'aria-label',
        ));
        static::assertStringContainsString('News 0', $this->attributeOf('[data-test="next"]', attribute: 'aria-label'));

        $this->client->request('GET', uri: '/feeds/' . self::feedAddress(self::BLOG)->recordKey());
        $this->client->clickLink('Blog 1');
        self::assertSelectorNotExists('[data-test="previous"]');
        static::assertStringContainsString('Blog 0', $this->attributeOf('[data-test="next"]', attribute: 'aria-label'));
        $this->client->click($this->client->getCrawler()->filter('[data-test="next"]')->link());
        self::assertSelectorTextSame('h1', text: 'Blog 0');
        static::assertStringContainsString('Blog 1', $this->attributeOf(
            '[data-test="previous"]',
            attribute: 'aria-label',
        ));
    }

    public function testAnArticleOfAFeedThatTheAccountDoesNotFollowIsNotFound(): void
    {
        $ids = self::addArticles('https://other.fake.test/feed.xml', count: 1, from: '2026-11-24 10:00:00');
        $this->signInAndFollow();

        foreach (['/articles/%s', '/articles/%s/original'] as $page) {
            $this->client->request('GET', uri: \sprintf($page, $ids[0]->toRfc4122()));

            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testTheOriginalOfAnArticleSendsToItsSiteAndMarksItRead(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $ids = self::addArticles(self::BLOG, count: 1, from: '2026-11-24 10:00:00');
        $this->signInAndFollow();
        $this->client->followRedirects(false);

        $this->client->request('GET', uri: \sprintf('/articles/%s/original', $ids[0]->toRfc4122()));

        self::assertResponseRedirects(self::BLOG . '/' . $ids[0]->toRfc4122(), expectedCode: 302);
        $this->client->request('GET', uri: '/feeds');
        self::assertSelectorExists('[data-test="articles-all-read"]');
    }

    /**
     * The answer sends the browser to the site in its header Location, and the reverse proxy gives the address of the
     * visitor in its headers: neither reaches Sentry with the transaction of the request.
     */
    public function testTheTransactionOfTheOriginalHoldsNeitherTheSiteNorTheAddressOfTheVisitor(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $ids = self::addArticles(self::BLOG, count: 1, from: '2026-11-24 10:00:00');
        $this->signInAndFollow();
        $this->client->followRedirects(false);
        FakeSentryTransport::reset();

        $this->client->request('GET', uri: \sprintf('/articles/%s/original', $ids[0]->toRfc4122()), server: [
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
            'HTTP_X_REAL_IP' => '203.0.113.7',
        ]);

        self::assertResponseRedirects(self::BLOG . '/' . $ids[0]->toRfc4122(), expectedCode: 302);
        $transactions = FakeSentryTransport::transactions();
        static::assertCount(1, $transactions);
        $trace = (string) json_encode($transactions[0]->getContexts()['trace'] ?? [], \JSON_UNESCAPED_SLASHES);
        static::assertStringContainsString('/original', $trace);
        static::assertStringNotContainsString('blog.fake.test', $trace);
        static::assertStringNotContainsString('203.0.113.7', $trace);
    }

    public function testAnArticleIsNotFoundAfterTheUnsubscriptionFromItsFeed(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $ids = self::addArticles(self::BLOG, count: 1, from: '2026-11-24 10:00:00');
        $this->signInAndFollow();
        $this->client->request('GET', uri: \sprintf('/articles/%s', $ids[0]->toRfc4122()));
        self::assertResponseIsSuccessful();

        FakeRepository::reset();
        $this->client->request('GET', uri: '/feeds');
        $this->client->request('GET', uri: \sprintf('/articles/%s', $ids[0]->toRfc4122()));

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnArticleWithoutContentSendsToItsSite(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [[
            'guid' => '1',
            'title' => 'Bare',
            'link' => 'https://blog.fake.test/bare',
        ]]);
        $this->signInAndFollow();

        $this->client->clickLink('Bare');

        self::assertSelectorTextContains('[data-test="article-no-content"]', text: 'Read it on its site');
    }

    private function attributeOf(string $selector, string $attribute): string
    {
        return (string) $this->client->getCrawler()->filter($selector)->attr($attribute);
    }
}
