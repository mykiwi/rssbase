<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Feed\Refresh\ForgottenFeeds;
use App\Feed\Statistics\StatisticsRebuild;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\Feed\RefreshesTheFeed;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The readings of a feed keep the counters of its statistics, and leave them as StatisticsRebuild computes them from
 * its articles.
 */
final class FeedStatisticsRepositoryTest extends KernelTestCase
{
    use AddsArticles;
    use RefreshesTheFeed;

    public function testAReadingCountsItsNewArticlesByDayAndBySection(): void
    {
        FakeWeb::feed(self::FEED, title: 'Blog', items: [
            self::item('c', 'https://www.blog.fake.test/culture/c', 'Wed, 25 Nov 2026 08:00:00 GMT'),
            self::item('b', 'https://blog.fake.test/sport/football/b', 'Tue, 24 Nov 2026 18:00:00 GMT'),
            self::item('a', 'https://blog.fake.test/sport/tennis/a', 'Tue, 24 Nov 2026 09:00:00 GMT'),
            self::item('d', null, 'Mon, 23 Nov 2026 23:30:00 GMT'),
        ]);

        $this->refresh();

        static::assertSame([['2026-11-23', 1], ['2026-11-24', 2], ['2026-11-25', 1]], $this->days());
        static::assertSame(
            [
                ['',               '',                 1, '2026-11-23 23:30:00'],
                ['blog.fake.test', '',                 3, '2026-11-24 09:00:00'],
                ['blog.fake.test', '/culture/',        1, '2026-11-25 08:00:00'],
                ['blog.fake.test', '/sport/',          2, '2026-11-24 09:00:00'],
                ['blog.fake.test', '/sport/football/', 1, '2026-11-24 18:00:00'],
                ['blog.fake.test', '/sport/tennis/',   1, '2026-11-24 09:00:00'],
            ],
            $this->sections(),
        );
        $this->assertTheCountersAreThoseOfTheArticles();
    }

    public function testAReadingAgainCountsOnlyTheNewArticles(): void
    {
        $tennis = self::item('a', 'https://blog.fake.test/sport/tennis/a', 'Tue, 24 Nov 2026 09:00:00 GMT');
        FakeWeb::feed(self::FEED, title: 'Blog', items: [$tennis]);
        $this->refresh();

        FakeWeb::feed(self::FEED, title: 'Blog', items: [
            self::item('e', 'https://blog.fake.test/sport/tennis/e', 'Wed, 25 Nov 2026 10:00:00 GMT'),
            $tennis,
        ]);
        $this->clock->sleep(3601);
        $this->refresh();
        $this->clock->sleep(3601);
        $this->refresh();

        static::assertSame([['2026-11-24', 1], ['2026-11-25', 1]], $this->days());
        static::assertSame(
            [
                ['blog.fake.test', '',               2, '2026-11-24 09:00:00'],
                ['blog.fake.test', '/sport/',        2, '2026-11-24 09:00:00'],
                ['blog.fake.test', '/sport/tennis/', 2, '2026-11-24 09:00:00'],
            ],
            $this->sections(),
        );
        $this->assertTheCountersAreThoseOfTheArticles();
    }

    /**
     * The date of the oldest article of a section stays where it was: it never goes forward.
     */
    public function testANewAddressMovesTheArticleToItsSectionsAndTheEmptiedSectionsLeave(): void
    {
        FakeWeb::feed(self::FEED, title: 'Blog', items: [
            self::item('b', 'https://blog.fake.test/sport/b', 'Wed, 25 Nov 2026 08:00:00 GMT'),
            self::item('a', 'https://blog.fake.test/sport/tennis/a', 'Tue, 24 Nov 2026 09:00:00 GMT'),
        ]);
        $this->refresh();

        FakeWeb::feed(self::FEED, title: 'Blog', items: [
            self::item('b', 'https://blog.fake.test/sport/b', 'Wed, 25 Nov 2026 08:00:00 GMT'),
            self::item('a', 'https://news.fake.test/culture/a', 'Tue, 24 Nov 2026 09:00:00 GMT'),
        ]);
        $this->clock->sleep(3601);
        $this->refresh();

        static::assertSame([['2026-11-24', 1], ['2026-11-25', 1]], $this->days());
        static::assertSame(
            [
                ['blog.fake.test', '',          1, '2026-11-24 09:00:00'],
                ['blog.fake.test', '/sport/',   1, '2026-11-24 09:00:00'],
                ['news.fake.test', '',          1, '2026-11-24 09:00:00'],
                ['news.fake.test', '/culture/', 1, '2026-11-24 09:00:00'],
            ],
            $this->sections(),
        );
    }

    public function testAnAddressThatChangesTwiceLeavesTheCountersOfItsArticle(): void
    {
        foreach ([
            'https://blog.fake.test/sport/a',
            'https://blog.fake.test/a',
            'https://blog.fake.test/sport/a?amp',
        ] as $link) {
            FakeWeb::feed(self::FEED, title: 'Blog', items: [
                self::item('b', 'https://blog.fake.test/sport/b', 'Wed, 25 Nov 2026 08:00:00 GMT'),
                self::item('a', $link, 'Tue, 24 Nov 2026 09:00:00 GMT'),
            ]);
            $this->clock->sleep(3601);
            $this->refresh();
        }

        $this->assertTheCountersAreThoseOfTheArticles();
    }

    public function testTheCountersOfAForgottenFeedLeaveWithItAndThoseOfTheOtherFeedsStay(): void
    {
        FakeWeb::feed(self::FEED, title: 'Blog', items: [
            self::item('a', 'https://blog.fake.test/sport/a', 'Tue, 24 Nov 2026 09:00:00 GMT'),
        ]);
        $this->refresh();
        $this->connection->executeStatement('UPDATE feed SET was_private = 1');
        self::addArticles('https://other.fake.test/feed.xml', count: 2, from: '2026-11-20 10:00');

        self::service(ForgottenFeeds::class)->erase();

        $other = $this->connection->fetchOne('SELECT feed_id FROM feed');
        foreach (['feed_day', 'feed_section'] as $table) {
            static::assertSame([$other], $this->connection->fetchFirstColumn("SELECT DISTINCT feed_id FROM {$table}"));
        }
    }

    /**
     * @return array<string, string>
     */
    private static function item(string $guid, ?string $link, string $date): array
    {
        return ['guid' => $guid, 'title' => $guid, 'pubDate' => $date, ...(null === $link ? [] : ['link' => $link])];
    }

    /**
     * @return list<list<mixed>>
     */
    private function days(): array
    {
        return $this->connection->fetchAllNumeric('SELECT day, article_count FROM feed_day ORDER BY day');
    }

    /**
     * @return list<list<mixed>>
     */
    private function sections(): array
    {
        return $this->connection->fetchAllNumeric(
            'SELECT site, path, article_count, first_published_at FROM feed_section ORDER BY site, path',
        );
    }

    private function assertTheCountersAreThoseOfTheArticles(): void
    {
        [$days, $sections] = [$this->days(), $this->sections()];

        StatisticsRebuild::run($this->connection, (int) $this->connection->fetchOne('SELECT feed_id FROM feed'));

        static::assertSame($this->days(), $days);
        static::assertSame($this->sections(), $sections);
    }
}
