<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

final class FeedPageTest extends WebTestCase
{
    use GetsServices;
    use InteractsWithLiveComponents;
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

    public function testThePageOfAFeedShowsItsReadAndEarlierArticlesAndMarksOnlyItsUnreadOnes(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        self::addArticles(self::BLOG, count: 1, from: '2026-11-01 10:00:00', prefix: 'Earlier');
        self::addArticles(self::BLOG, count: 3, from: '2026-11-24 10:00:00');
        self::service(Connection::class)->executeStatement('UPDATE feed SET entry_count = 3');
        $this->signInAndFollow();
        $this->client->clickLink('Article 2');

        $page = $this->feedPage();

        static::assertSame(
            ['Article 2' => 'read', 'Article 1' => 'unread', 'Article 0' => 'unread', 'Earlier 0' => 'earlier'],
            self::states($page->render()->crawler()),
        );
        $render = $page
            ->call('markPage', [
                'ids' => $page->render()->crawler()->filter('[data-test="mark-page"]')->attr('data-live-ids-param'),
            ])
            ->render()
            ->crawler();
        static::assertSame(
            ['Article 2' => 'read', 'Article 1' => 'read', 'Article 0' => 'read', 'Earlier 0' => 'earlier'],
            self::states($render),
        );
        static::assertCount(0, $render->filter('[data-test="mark-page"]'));
    }

    public function testMarkingAPageOfAFeedShowsItsNextPage(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        self::addArticles(self::BLOG, count: 60, from: '2026-11-01 00:00:00');
        $this->signInAndFollow();
        $page = $this->feedPage();

        $render = $page
            ->call('markPage', [
                'ids' => $page->render()->crawler()->filter('[data-test="mark-page"]')->attr('data-live-ids-param'),
            ])
            ->render()
            ->crawler();

        static::assertCount(10, $render->filter('[data-test="article"]'));
        static::assertSame('Article 9', $render->filter('[data-test="article-title"]')->first()->text());
    }

    public function testTheCheckOfALineOfAFeedTonesTheLineDownAndThePageStays(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        self::addArticles(self::BLOG, count: 2, from: '2026-11-24 10:00:00');
        $this->signInAndFollow();
        $page = $this->feedPage();
        $line = $page->render()->crawler()->filter('[data-test="article"]')->eq(1);

        $render = $page
            ->call('markArticle', ['id' => $line->filter('[data-test="mark-read"]')->attr('data-live-id-param')])
            ->render()
            ->crawler();

        static::assertSame(['Article 1' => 'unread', 'Article 0' => 'read'], self::states($render));
        static::assertCount(0, $render->filter('[data-test="article"]')->eq(1)->filter('[data-test="mark-read"]'));
        static::assertCount(1, $render->filter('[data-test="marked"]'));
    }

    public function testAFeedThatTheAccountDoesNotFollowIsNotFound(): void
    {
        self::addArticles('https://other.fake.test/feed.xml', count: 1, from: '2026-11-24 10:00:00');
        $this->signInAndFollow();

        $this->client->request('GET', '/feeds/' . self::feedAddress('https://other.fake.test/feed.xml')->recordKey());

        self::assertResponseStatusCodeSame(404);
    }

    private function feedPage(): TestLiveComponent
    {
        return $this->createLiveComponent(
            'ArticleList',
            ['feed' => self::feedAddress(self::BLOG)->recordKey()],
            $this->client,
        );
    }

    /**
     * @return array<string, string> the state of each line, by title
     */
    private static function states(Crawler $page): array
    {
        $states = [];
        $page->filter('[data-test="article"]')->each(static function (Crawler $line) use (&$states): void {
            $states[$line->filter('[data-test="article-title"]')->text()] = (string) $line->attr('data-state');
        });

        return $states;
    }
}
