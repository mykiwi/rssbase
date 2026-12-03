<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * "Mark this page as read" on "Articles", and its "Undo".
 */
final class MarkPageTest extends WebTestCase
{
    use InteractsWithLiveComponents;
    use SignsInToRead;

    public function testMarkingThePageAsReadShowsTheUnreadArticlesThatFollowedAndUndoBringsItBack(): void
    {
        $this->readSixtyArticles();
        $list = $this->articleList();
        $ids = self::idsToMark($list->render()->crawler());

        $marked = $list->call('markPage', ['ids' => $ids])->render()->crawler();

        static::assertSame(
            '50 articles marked as read.',
            $marked->filter('[data-test="marked"] [data-slot="alert-description"]')->text(),
        );
        static::assertCount(10, $marked->filter('[data-test="article"]'));
        static::assertSame('Article 9', $marked->filter('[data-test="article-title"]')->first()->text());

        $restored = $list->call('restore')->render()->crawler();

        static::assertCount(0, $restored->filter('[data-test="marked"]'));
        static::assertSame('Article 59', $restored->filter('[data-test="article-title"]')->first()->text());
    }

    public function testMarkingTheLastPageShowsTheFirstPageAgain(): void
    {
        $this->readSixtyArticles();
        $first = $this->client->getCrawler();
        $this->client->clickLink('Older articles');
        $last = $this->articleList(['before' => self::cursorOf($first->filter('[data-test="older"]')->attr('href'))]);

        $render = $last
            ->call('markPage', ['ids' => self::idsToMark($last->render()->crawler())])
            ->render()
            ->crawler();

        static::assertCount(50, $render->filter('[data-test="article"]'));
        static::assertSame('Article 59', $render->filter('[data-test="article-title"]')->first()->text());
    }

    public function testAnArticleThatThePageDidNotShowStaysUnread(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        self::addArticles(self::BLOG, count: 2, from: '2026-11-24 10:00:00');
        $this->signInAndFollow();
        $list = $this->articleList();
        $ids = self::idsToMark($list->render()->crawler());
        self::addArticles(self::BLOG, count: 1, from: '2026-11-25 10:00:00', prefix: 'Arrived');

        $render = $list->call('markPage', ['ids' => $ids])->render()->crawler();

        static::assertSame(
            ['Arrived 0'],
            $render->filter('[data-test="article-title"]')->each(static fn($title): string => $title->text()),
        );
    }

    private function readSixtyArticles(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        self::addArticles(self::BLOG, count: 60, from: '2026-11-01 00:00:00');
        $this->signInAndFollow();
    }

    /**
     * @param array<string, mixed> $props
     */
    private function articleList(array $props = []): TestLiveComponent
    {
        return $this->createLiveComponent('ArticleList', $props, $this->client);
    }

    private static function idsToMark(Crawler $page): string
    {
        return (string) $page->filter('[data-test="mark-page"]')->attr('data-live-ids-param');
    }

    private static function cursorOf(?string $href): string
    {
        $query = [];
        parse_str((string) parse_url((string) $href, \PHP_URL_QUERY), $query);

        return \is_string($query['before'] ?? null) ? $query['before'] : '';
    }
}
