<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use App\Twig\Components\UnreadCount;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\TwigComponent\Test\RenderedComponent;

final class RefreshTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use InteractsWithLiveComponents;
    use SignsInToRead;

    private ClockInterface $clock;

    public function testTheArticlesThatARefreshBringsShowAtTheNextOpeningAndCountAtOnce(): void
    {
        $this->readTheBlogAtLogin();
        $this->clock->sleep(301);
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [
            ['guid' => '2', 'title' => 'Fresh'],
            ['guid' => '1', 'title' => 'First'],
        ]);
        $list = $this->articleList();

        $render = $list->call('refresh')->render();

        static::assertSame(['First'], self::titles($render));
        // A short page has no button at its end: the one under the title is in view.
        static::assertCount(0, $render->crawler()->filter('[data-test="mark-page-end"]'));
        $this->assertComponentEmitEvent($list, UnreadCount::CHANGED);
        static::assertSame(
            '2',
            trim(
                $this
                    ->createLiveComponent('UnreadCount', client: $this->client)
                    ->render()
                    ->crawler()
                    ->filter('[aria-hidden="true"]')
                    ->text(),
            ),
        );
        // The reading ended: the list waits for nothing.
        static::assertSame('Refresh', trim($render->crawler()->filter('[data-test="refresh"]')->text()));
        static::assertSame('live', $render->crawler()->filter('[data-test="articles"]')->attr('data-controller'));
        static::assertCount(0, $render->crawler()->filter('[data-test="reading-progress"]'));

        static::assertSame(['Fresh', 'First'], self::titles($this->articleList()->render()));
    }

    public function testMarkingThePageReadLeavesTheArticlesThatArrivedUnreadAndShowsThem(): void
    {
        $this->readTheBlogAtLogin();
        $this->clock->sleep(301);
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [
            ['guid' => '2', 'title' => 'Fresh'],
            ['guid' => '1', 'title' => 'First'],
        ]);
        $list = $this->articleList();
        $ids = $list
            ->call('refresh')
            ->render()
            ->crawler()
            ->filter('[data-test="mark-page"]')
            ->attr('data-live-ids-param');

        $render = $list->call('markPage', ['ids' => $ids])->render();

        // Nothing that the page showed is left: the article that arrived shows, unread.
        static::assertSame(['Fresh'], self::titles($render));
    }

    public function testAnEmptyListShowsTheArticlesThatArriveAtOnce(): void
    {
        $this->readTheBlogAtLogin();
        $list = $this->articleList();
        $ids = $list->render()->crawler()->filter('[data-test="mark-page"]')->attr('data-live-ids-param');
        $list->call('markPage', ['ids' => $ids]);
        $this->clock->sleep(301);
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [
            ['guid' => '2', 'title' => 'Fresh'],
            ['guid' => '1', 'title' => 'First'],
        ]);

        $render = $list->call('refresh')->render();

        static::assertSame(['Fresh'], self::titles($render));
    }

    public function testTheLineUnderTheTitleShowsTheFeedsReadWhileOthersWait(): void
    {
        self::follow(self::NEWS, title: 'News');
        FakeWeb::feed(self::NEWS, title: 'News', items: [['guid' => 'n', 'title' => 'News']]);
        $this->readTheBlogAtLogin();
        $this->clock->sleep(301);
        $list = $this->articleList();
        $list->call('refresh');
        // The reading of News has not ended yet.
        $connection = self::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('UPDATE feed SET requested_at = :now WHERE url = :url', [
            'now' => $this->clock->now()->format('Y-m-d H:i:s'),
            'url' => self::NEWS,
        ]);

        $render = $list->refresh()->render();

        $progress = $render->crawler()->filter('[data-test="reading-progress"]');
        static::assertSame('1', $progress->attr('aria-valuenow'));
        static::assertSame('2', $progress->attr('aria-valuemax'));
        static::assertSame('1 of 2 feeds read', $progress->attr('aria-valuetext'));
        static::assertSame('Refreshing…', trim($render->crawler()->filter('[data-test="refresh"]')->text()));
        static::assertSame(
            'hearReadings',
            $render->crawler()->filter('[data-test="articles"]')->attr('data-account-listener-action-value'),
        );

        // The end of a reading, as the hub announces it.
        $list->call('hearReadings');

        $this->assertComponentEmitEvent($list, UnreadCount::CHANGED);
    }

    public function testRefreshDoesNotReadAFeedReadInTheLastFiveMinutes(): void
    {
        $this->readTheBlogAtLogin();
        $this->clock->sleep(299);
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [
            ['guid' => '2', 'title' => 'Fresh'],
            ['guid' => '1', 'title' => 'First'],
        ]);

        $render = $this->articleList()->call('refresh')->render();

        static::assertSame(['First'], self::titles($render));
        static::assertCount(1, array_keys(FakeAtProtoNetwork::requests(), 'GET ' . self::BLOG, strict: true));
    }

    public function testRefreshOnThePageOfAFeedReadsThisFeedOnly(): void
    {
        self::follow(self::NEWS, title: 'News');
        FakeWeb::feed(self::NEWS, title: 'News', items: [['guid' => 'n', 'title' => 'News']]);
        $this->readTheBlogAtLogin();
        $this->clock->sleep(301);

        $this->articleList(['feed' => self::feedAddress(self::BLOG)->recordKey()])->call('refresh');

        static::assertCount(2, array_keys(FakeAtProtoNetwork::requests(), 'GET ' . self::BLOG, strict: true));
        static::assertCount(1, array_keys(FakeAtProtoNetwork::requests(), 'GET ' . self::NEWS, strict: true));
    }

    private function readTheBlogAtLogin(): void
    {
        $this->clock = self::mockTime(new \DateTimeImmutable('2026-11-25 12:00:00'));
        self::follow(self::BLOG, title: 'The Blog');
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [['guid' => '1', 'title' => 'First']]);
        $this->signInAndFollow();
    }

    /**
     * @return list<string>
     */
    private static function titles(RenderedComponent $render): array
    {
        return $render
            ->crawler()
            ->filter('[data-test="article-title"]')
            ->each(static fn($title): string => $title->text());
    }

    /**
     * @param array<string, mixed> $props
     */
    private function articleList(array $props = []): \Symfony\UX\LiveComponent\Test\TestLiveComponent
    {
        return $this->createLiveComponent('ArticleList', $props, $this->client);
    }
}
