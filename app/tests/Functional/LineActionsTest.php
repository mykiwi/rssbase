<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Article\Shelf;
use App\Tests\Fake\FakeAtProtoNetwork;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * The actions of a line: the star and the clock, which keep its article in "Favorites" and "Read later", and the
 * check, which marks it as read and takes it out of "Read later", with "Undo".
 */
final class LineActionsTest extends WebTestCase
{
    use InteractsWithLiveComponents;
    use SignsInToRead;

    public function testTheCheckOfALineMarksItsArticleReadOnThePageWhereItIsAndUndoBringsItBack(): void
    {
        $this->addAndFollow(60);
        $list = $this->list();
        $id = (string) $list
            ->render()
            ->crawler()
            ->filter('[data-test="article"]')
            ->eq(1)
            ->filter('[data-test="mark-read"]')
            ->attr('data-live-id-param');

        $marked = $list->call('markArticle', ['id' => $id])->render()->crawler();

        static::assertSame(
            '1 article marked as read.',
            $marked->filter('[data-test="marked"] [data-slot="alert-description"]')->text(),
        );
        $titles = self::titles($marked);
        static::assertCount(50, $titles);
        static::assertSame(['Article 59', 'Article 57'], \array_slice($titles, offset: 0, length: 2));
        static::assertSame('Article 9', $titles[49]);

        $restored = $list->call('restore')->render()->crawler();

        static::assertSame(['Article 59', 'Article 58'], \array_slice(self::titles($restored), offset: 0, length: 2));
    }

    public function testTheStarKeepsAnArticleInFavoritesReadOrNotUntilTheReaderRemovesIt(): void
    {
        $ids = $this->addAndFollow(3);
        $articles = $this->list();

        $render = $articles->call('shelve', self::shelve($ids[1], 'favorites'))->render()->crawler();

        static::assertSame(
            ['false', 'true', 'false'],
            $render
                ->filter('[data-test="favorites"]')
                ->each(static fn(Crawler $star): string => (string) $star->attr('aria-pressed')),
        );
        $articles->call('markArticle', ['id' => $ids[1]->toRfc4122()]);
        $favorites = $this->list(Shelf::Favorites)->render()->crawler();
        static::assertSame(['Article 1'], self::titles($favorites));
        static::assertSame('read', $favorites->filter('[data-test="article"]')->attr('data-state'));
        static::assertCount(0, $favorites->filter('[data-test="mark-read"]'));

        $removed = $this
            ->list(Shelf::Favorites)
            ->call('unshelve', self::shelve($ids[1], 'favorites'))
            ->render()
            ->crawler();

        static::assertCount(1, $removed->filter('[data-test="shelf-empty"]'));
    }

    public function testReadLaterKeepsAnOpenedArticleUntilItsCheckWhoseUndoPutsItBack(): void
    {
        $ids = $this->addAndFollow(2);
        $this->list()->call('shelve', self::shelve($ids[0], 'later'));
        $this->client->request('GET', '/articles/' . $ids[0]->toRfc4122());
        $later = $this->list(Shelf::Later);
        static::assertSame(['Article 0'], self::titles($later->render()->crawler()));

        $checked = $later->call('markArticle', ['id' => $ids[0]->toRfc4122()])->render()->crawler();

        static::assertSame(
            '1 article marked as read.',
            $checked->filter('[data-test="marked"] [data-slot="alert-description"]')->text(),
        );
        static::assertCount(1, $checked->filter('[data-test="shelf-empty"]'));

        $restored = $later->call('restore')->render()->crawler();

        static::assertSame(['Article 0'], self::titles($restored));
        static::assertSame('read', $restored->filter('[data-test="article"]')->attr('data-state'));
    }

    public function testMarkingAPageAsReadKeepsItsArticlesInReadLater(): void
    {
        $ids = $this->addAndFollow(2);
        $articles = $this->list();
        $articles->call('shelve', self::shelve($ids[0], 'later'));

        $articles->call('markPage', ['ids' => implode(',', array_map(
            static fn(Uuid $id): string => $id->toRfc4122(),
            $ids,
        ))]);

        static::assertSame(['Article 0'], self::titles($this->list(Shelf::Later)->render()->crawler()));
    }

    public function testTheHistoryPutsItsArticlesOnTheShelves(): void
    {
        $ids = $this->addAndFollow(1);
        $this->client->request('GET', '/articles/' . $ids[0]->toRfc4122());
        $history = $this->createLiveComponent('HistoryList', client: $this->client);

        $render = $history->call('shelve', self::shelve($ids[0], 'later'))->render()->crawler();

        static::assertSame('true', $render->filter('[data-test="later"]')->attr('aria-pressed'));
        static::assertCount(0, $render->filter('[data-test="mark-read"]'));
        static::assertSame(['Article 0'], self::titles($this->list(Shelf::Later)->render()->crawler()));
    }

    public function testEachShelfHasItsPageInTheMenu(): void
    {
        $this->addAndFollow(1);

        $this->client->clickLink('Read later');

        self::assertRouteSame('later');
        self::assertSelectorTextSame('h1', text: 'Read later');
        self::assertSelectorTextSame('[data-test="shelf-empty"] h2', text: 'Nothing to read later');
        self::assertSelectorNotExists('[data-test="mark-page"]');
        $this->client->clickLink('Favorites');
        self::assertRouteSame('favorites');
        self::assertSelectorTextSame('[aria-current="page"]', text: 'Favorites');
    }

    /**
     * @return list<Uuid> Article 0 to Article $count - 1, the oldest first, all unread
     */
    private function addAndFollow(int $count): array
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $articles = self::addArticles(self::BLOG, $count, from: '2026-11-01 00:00:00');
        $this->signInAndFollow();

        return $articles;
    }

    /**
     * @param ?Shelf $shelf null for the unread articles
     */
    private function list(?Shelf $shelf = null): TestLiveComponent
    {
        return $this->createLiveComponent('ArticleList', ['shelf' => $shelf], $this->client);
    }

    /**
     * @return array{id: string, shelf: string} the arguments of "shelve" and "unshelve"
     */
    private static function shelve(Uuid $id, string $shelf): array
    {
        return ['id' => $id->toRfc4122(), 'shelf' => $shelf];
    }

    /**
     * @return list<string>
     */
    private static function titles(Crawler $page): array
    {
        return $page->filter('[data-test="article-title"]')->each(static fn(Crawler $title): string => $title->text());
    }
}
