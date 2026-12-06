<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;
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
        $this->readArticles(60);
        $list = $this->articleList();
        $page = $list->render()->crawler();
        $ids = self::idsToMark($page);
        // The same button waits at the end of the page.
        static::assertSame($ids, $page->filter('[data-test="mark-page-end"]')->attr('data-live-ids-param'));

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
        $this->readArticles(60);
        $last = $this->articleList(['before' => self::cursorOf($this->client->getCrawler(), link: 'older')]);

        $render = $last
            ->call('markPage', ['ids' => self::idsToMark($last->render()->crawler())])
            ->render()
            ->crawler();

        static::assertCount(50, $render->filter('[data-test="article"]'));
        static::assertSame('Article 59', $render->filter('[data-test="article-title"]')->first()->text());
    }

    public function testMarkingAPageReachedByNewerShowsTheUnreadArticlesThatFollowedIt(): void
    {
        $this->readArticles(150);
        $first = $this->articleList()->render()->crawler();
        $second = $this
            ->articleList(['before' => self::cursorOf($first, link: 'older')])
            ->render()
            ->crawler();
        $third = $this
            ->articleList(['before' => self::cursorOf($second, link: 'older')])
            ->render()
            ->crawler();
        $back = $this->articleList(['after' => self::cursorOf($third, link: 'newer')]);
        static::assertSame(
            'Article 99',
            $back->render()->crawler()->filter('[data-test="article-title"]')->first()->text(),
        );

        $render = $back
            ->call('markPage', ['ids' => self::idsToMark($back->render()->crawler())])
            ->render()
            ->crawler();

        static::assertSame('Article 49', $render->filter('[data-test="article-title"]')->first()->text());
    }

    public function testAPageThatAnotherTabMarkedShowsTheFirstPage(): void
    {
        $this->readArticles(60);
        $before = self::cursorOf($this->articleList()->render()->crawler(), link: 'older');
        $otherTab = $this->articleList(['before' => $before]);
        $ids = self::idsToMark($otherTab->render()->crawler());
        $otherTab->call('markPage', ['ids' => $ids]);
        $thisTab = $this->articleList(['before' => $before]);

        $render = $thisTab->call('markPage', ['ids' => $ids])->render()->crawler();

        static::assertCount(50, $render->filter('[data-test="article"]'));
        static::assertSame('Article 59', $render->filter('[data-test="article-title"]')->first()->text());
    }

    public function testAnActionMarksAPageOfArticlesAtMost(): void
    {
        $articles = $this->readArticles(60);
        $list = $this->articleList();

        $render = $list
            ->call('markPage', ['ids' => implode(',', array_map(
                static fn($id): string => $id->toRfc4122(),
                $articles,
            ))])
            ->render()
            ->crawler();

        static::assertSame(
            '50 articles marked as read.',
            $render->filter('[data-test="marked"] [data-slot="alert-description"]')->text(),
        );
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

    /**
     * @return list<Uuid> Article 0 to Article $count - 1, the oldest first, all unread
     */
    private function readArticles(int $count): array
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $articles = self::addArticles(self::BLOG, $count, from: '2026-11-01 00:00:00');
        $this->signInAndFollow();

        return $articles;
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

    /**
     * The cursor of the link to the older or the newer page.
     */
    private static function cursorOf(Crawler $page, string $link): string
    {
        $query = [];
        parse_str(
            (string) parse_url((string) $page->filter("[data-test=\"{$link}\"]")->attr('href'), \PHP_URL_QUERY),
            $query,
        );
        $cursor = $query['older' === $link ? 'before' : 'after'] ?? null;

        return \is_string($cursor) ? $cursor : '';
    }
}
