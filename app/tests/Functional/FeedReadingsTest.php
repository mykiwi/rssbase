<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedFailure;
use App\Repository\FeedReadingRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The failure of the last reading of a feed at the head of its page, and the history of its readings in its
 * statistics.
 */
final class FeedReadingsTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GetsServices;
    use InteractsWithLiveComponents;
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

    public function testAnOlderYearShowsItsReadingsAndOutagesWithThePublicationCalendar(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07T12:00:00Z'));
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        self::addArticles(self::BLOG, count: 3, from: '2025-03-04 10:00:00');
        $this->signInAndFollow();
        self::read(self::BLOG, ['2025-03-10' => [FeedFailure::Unreachable], '2025-03-11' => [null]]);
        $statistics = $this->createLiveComponent(
            'FeedStatistics',
            ['feed' => self::feedAddress(self::BLOG)->recordKey()],
            $this->client,
        );

        $render = $statistics->call('showYear', ['year' => 2025])->render()->crawler();

        static::assertCount(1, $render->filter('[data-test="calendar-periods"]'));
        static::assertCount(365, $render->filter('#activity-grid-2025 td[data-date]'));
        static::assertCount(365, $render->filter('#readings-grid-2025 td[data-date]'));
        static::assertSame(
            'Mar 10, 2025: 1 failed reading, unreachable',
            $render->filter('#readings-grid-2025 [data-date="2025-03-10"]')->attr('aria-label'),
        );
        static::assertSame(
            ['On Mar 10, 2025 · unreachable'],
            $render->filter('[data-test="outage"]')->each(static fn(Crawler $outage): string => $outage->text()),
        );
    }

    public function testTheReadingsOfAFeedThatTheAccountDoesNotFollowStayHidden(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07T12:00:00Z'));
        FakeAtProtoNetwork::makeUnreachable('other.fake.test');
        self::addArticles('https://other.fake.test/feed.xml', count: 2, from: '2026-12-06 10:00:00');
        self::service(Connection::class)->executeStatement("UPDATE feed SET failure = 'unreachable'");
        self::read('https://other.fake.test/feed.xml', ['2026-12-06' => [FeedFailure::Unreachable]]);
        $this->signInAndFollow();

        $render = $this
            ->createLiveComponent(
                'FeedStatistics',
                ['feed' => self::feedAddress('https://other.fake.test/feed.xml')->recordKey()],
                $this->client,
            )
            ->render()
            ->crawler();

        static::assertCount(0, $render->filter('[data-test="feed-failure"]'));
        static::assertCount(0, $render->filter('[data-test="readings"]'));
    }

    public function testTheReadingsSpeakTheLanguageOfTheSite(): void
    {
        $translator = self::service(TranslatorInterface::class);

        static::assertSame("7 déc. 2026\u{A0}: 3 échecs de lecture, injoignable", $translator->trans(
            'statistics.readings.day.failed',
            ['date' => new \DateTimeImmutable('2026-12-07'), 'count' => 3, 'failures' => 'injoignable'],
            locale: 'fr',
        ));
        static::assertSame('Du 2 déc. 2026 au 3 déc. 2026', $translator->trans(
            'statistics.readings.outage.range',
            ['first' => new \DateTimeImmutable('2026-12-02'), 'last' => new \DateTimeImmutable('2026-12-03')],
            locale: 'fr',
        ));
    }

    /**
     * Readings of a feed that RssBase knows, at 10:00 in UTC on their days.
     *
     * @param array<string, list<?FeedFailure>> $days the result of each reading, null when it succeeded
     */
    private static function read(string $feed, array $days): void
    {
        $feedId = self::service(Connection::class)
            ->fetchOne('SELECT feed_id FROM feed WHERE url = :url', ['url' => $feed]);
        static::assertIsInt($feedId);
        foreach ($days as $day => $results) {
            foreach ($results as $result) {
                self::service(FeedReadingRepository::class)
                    ->countReading($feedId, $result, new \DateTimeImmutable("{$day}T10:00:00Z"));
            }
        }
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
