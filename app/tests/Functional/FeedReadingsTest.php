<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedFailure;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The failure of the last reading of a feed at the head of its page, and the history of its readings in its
 * statistics.
 */
final class FeedReadingsTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CountsReadings;
    use GetsServices;
    use SignsInToRead;

    public function testAFeedThatNeverAnsweredSaysItAndShowsItsReadingsWithoutArticles(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07T12:00:00Z'));
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $this->signInAndFollow();

        $this->client->request('GET', self::feedPage(self::BLOG));

        self::assertSelectorTextSame('[data-test="feed-failure"]', text: 'Not responding · unreachable');
        self::assertSelectorNotExists('[data-test="statistics-summary"]');
        self::assertSelectorNotExists('[data-test="activity"]');
        self::assertSelectorTextSame('[data-test="readings-line"]', text: 'Dec 7, 2026: 1 failed reading, unreachable');
        self::assertSelectorTextSame('[data-test="outage"]', text: 'Since Dec 7, 2026 · unreachable');
        // The empty list promises no article in a moment from a feed that does not answer.
        self::assertSelectorTextSame(
            '[data-test="articles-waiting"]',
            text: 'No articles yet The articles of this feed will show here once RssBase has read them.',
        );
    }

    public function testAFeedThatStoppedAnsweringSaysSinceWhen(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07T12:00:00Z'));
        self::follow(self::BLOG, title: 'The Blog');
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [['guid' => 'a', 'title' => 'A']]);
        $this->signInAndFollow();
        $this->client->request('GET', self::feedPage(self::BLOG));
        self::assertSelectorNotExists('[data-test="feed-failure"]');
        self::assertSelectorTextSame('[data-test="no-outage"]', text: 'No outage in this period');

        self::service(Connection::class)
            ->executeStatement("UPDATE feed SET failure = 'not_found', last_succeeded_at = '2026-12-03 10:00:00'");
        $this->client->request('GET', self::feedPage(self::BLOG));

        self::assertSelectorTextSame(
            '[data-test="feed-failure"]',
            text: 'Not responding since December 3, 2026 · not found',
        );
    }

    public function testTheGridShowsTheDaysReadFailedOrNotReadAndTheLastOutages(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07T12:00:00Z'));
        self::follow(self::BLOG, title: 'The Blog');
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [['guid' => 'a', 'title' => 'A']]);
        $this->signInAndFollow();
        self::read(self::BLOG, [
            '2026-12-01' => [null],
            '2026-12-02' => [FeedFailure::Unreachable, null],
            '2026-12-03' => [FeedFailure::Unreachable],
            '2026-12-05' => [null],
            '2026-12-06' => [FeedFailure::NotFound, FeedFailure::Unreachable, null],
        ]);

        $this->client->request('GET', self::feedPage(self::BLOG));

        $readings = $this->client->getCrawler()->filter('[data-test="readings"]');
        static::assertSame(
            [
                'Nov 30, 2026: before the history',
                'Dec 1, 2026: read',
                'Dec 2, 2026: 1 failed reading, unreachable',
                'Dec 3, 2026: 1 failed reading, unreachable',
                'Dec 4, 2026: not read',
                'Dec 5, 2026: read',
                'Dec 6, 2026: 2 failed readings, unreachable, not found',
                'Dec 7, 2026: read',
            ],
            \array_slice(self::dayLabels($readings), offset: -8),
        );
        static::assertSame(
            ['On Dec 6, 2026 · unreachable, not found', 'From Dec 2, 2026 to Dec 3, 2026 · unreachable'],
            $readings->filter('[data-test="outage"]')->each(static fn(Crawler $outage): string => $outage->text()),
        );
        static::assertSame(
            ['2026-12-01' => null, '2026-12-02' => '1', '2026-12-03' => '1', '2026-12-04' => null, '2026-12-06' => '4'],
            array_map(
                static fn(string $day): ?string => $readings->filter("[data-date=\"{$day}\"]")->attr('data-failures'),
                array_combine(['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-06'], [
                    '2026-12-01',
                    '2026-12-02',
                    '2026-12-03',
                    '2026-12-04',
                    '2026-12-06',
                ]),
            ),
        );
        static::assertStringContainsString(
            'Before the history',
            $readings->filter('[data-test="readings-legend"]')->text(),
        );
        self::assertSelectorTextContains('#activity-note', text: 'did not read the feed: see "Readings".');
    }

    public function testAnOutageOfAFeedThatAnswersAgainIsOver(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07T12:00:00Z'));
        self::follow(self::BLOG, title: 'The Blog');
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [['guid' => 'a', 'title' => 'A']]);
        $this->signInAndFollow();
        // Failed yesterday and this morning, then read at the sign-in: the last reading succeeded.
        self::read(self::BLOG, [
            '2026-12-06' => [FeedFailure::Unreachable],
            '2026-12-07' => [FeedFailure::Unreachable],
        ]);

        $this->client->request('GET', self::feedPage(self::BLOG));

        self::assertSelectorNotExists('[data-test="feed-failure"]');
        self::assertSelectorTextSame('[data-test="outage"]', text: 'From Dec 6, 2026 to Dec 7, 2026 · unreachable');
    }

    public function testTheCalendarOfAFeedWithoutReadingsLeadsToNoReadings(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07T12:00:00Z'));
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        self::addArticles(self::BLOG, count: 3, from: '2026-12-05 10:00:00');
        $this->signInAndFollow();
        // As a feed not read since the delivery of the history.
        self::service(Connection::class)->executeStatement('DELETE FROM feed_reading_day');

        $this->client->request('GET', self::feedPage(self::BLOG));

        self::assertSelectorNotExists('[data-test="readings"]');
        self::assertSelectorTextSame(
            '#activity-note',
            text: 'Days in UTC. RssBase reads a feed only while one of its readers comes back within 30 days.',
        );
    }

    /**
     * @return list<string> what each day of the grid says, in order
     */
    private static function dayLabels(Crawler $readings): array
    {
        $days = $readings
            ->filter('td[data-date]')
            ->each(static fn(Crawler $day): array => [
                (string) $day->attr('data-date'),
                (string) $day->attr('aria-label'),
            ]);
        sort($days);

        return array_column($days, 1);
    }

    private static function feedPage(string $feed): string
    {
        return '/feeds/' . self::feedAddress($feed)->recordKey();
    }
}
