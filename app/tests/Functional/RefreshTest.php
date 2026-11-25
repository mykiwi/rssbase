<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

final class RefreshTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use InteractsWithLiveComponents;
    use SignsInToRead;

    private ClockInterface $clock;

    public function testRefreshBringsTheArticlesPublishedSinceTheLastReadingAtTheHead(): void
    {
        $this->readTheBlogAtLogin();
        $this->clock->sleep(301);
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [
            ['guid' => '2', 'title' => 'Fresh'],
            ['guid' => '1', 'title' => 'First'],
        ]);

        $render = $this->articleList()->call('refresh')->render();

        static::assertSame(
            ['Fresh', 'First'],
            $render
                ->crawler()
                ->filter('[data-test="article-title"]')
                ->each(static fn($title): string => $title->text()),
        );
        // The reading ended: the list waits for nothing.
        static::assertSame('Refresh', trim($render->crawler()->filter('[data-test="refresh"]')->text()));
        static::assertSame('live', $render->crawler()->filter('[data-test="articles"]')->attr('data-controller'));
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

        static::assertSame(
            ['First'],
            $render
                ->crawler()
                ->filter('[data-test="article-title"]')
                ->each(static fn($title): string => $title->text()),
        );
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
     * @param array<string, mixed> $props
     */
    private function articleList(array $props = []): \Symfony\UX\LiveComponent\Test\TestLiveComponent
    {
        return $this->createLiveComponent('ArticleList', $props, $this->client);
    }
}
