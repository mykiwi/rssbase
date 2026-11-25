<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeWeb;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class FeedPageTest extends WebTestCase
{
    use SignsInToRead;

    public function testTheNameOfAFeedOpensThePageOfItsArticles(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        self::follow(self::NEWS, title: null);
        FakeWeb::feed(self::BLOG, title: 'Blog', site: 'https://blog.fake.test/', items: [[
            'guid' => '1',
            'title' => 'Post',
        ]]);
        FakeWeb::feed(self::NEWS, title: 'News', items: [['guid' => '2', 'title' => 'News item']]);
        $this->signInAndFollow();

        $this->client->clickLink('The Blog');

        self::assertRouteSame('feeds_show');
        self::assertSelectorTextSame('h1', text: 'The Blog');
        self::assertSelectorTextSame('[data-test="feed-site"]', text: 'blog.fake.test');
        static::assertSame(
            ['Post'],
            $this->client
                ->getCrawler()
                ->filter('[data-test="article-title"]')
                ->each(static fn($title): string => $title->text()),
        );
    }

    public function testAFeedThatTheAccountDoesNotFollowIsNotFound(): void
    {
        self::addArticles('https://other.fake.test/feed.xml', count: 1, from: '2026-11-24 10:00:00');
        $this->signInAndFollow();

        $this->client->request('GET', '/feeds/' . self::feedAddress('https://other.fake.test/feed.xml')->recordKey());

        self::assertResponseStatusCodeSame(404);
    }
}
