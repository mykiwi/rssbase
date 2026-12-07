<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\GetsServices;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The live component of the statistics of a feed: the choice of a year, a feed that the account does not follow, and
 * the numbers in the language of the site.
 */
final class FeedStatisticsComponentTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GetsServices;
    use InteractsWithLiveComponents;
    use SignsInToRead;

    public function testAYearOfAnOlderFeedShowsItsCalendarAndStatisticsStayOpen(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07 12:00:00'));
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        self::addArticles(self::BLOG, count: 3, from: '2025-03-04 10:00:00');
        self::addArticles(self::BLOG, count: 1, from: '2026-12-06 10:00:00');
        $this->signInAndFollow();
        $statistics = $this->createLiveComponent(
            'FeedStatistics',
            ['feed' => self::feedAddress(self::BLOG)->recordKey()],
            $this->client,
        );
        static::assertSame(
            ['Last 12 months', '2026', '2025'],
            $statistics
                ->render()
                ->crawler()
                ->filter('[data-test="calendar-period"]')
                ->each(static fn(Crawler $period): string => $period->text()),
        );

        $render = $statistics->call('showYear', ['year' => 2025])->render()->crawler();

        static::assertNotNull($render->filter('[data-test="statistics"]')->attr('open'));
        static::assertSame('2025', $render->filter('[aria-pressed="true"]')->text());
        static::assertCount(365, $render->filter('[data-test="activity-grid"] td[data-date]'));
        static::assertSame(
            '3 articles on Mar 4, 2025',
            $render->filter('[data-date="2025-03-04"]')->attr('aria-label'),
        );

        $render = $statistics->call('showYear', ['year' => 1999])->render()->crawler();

        static::assertSame('Last 12 months', $render->filter('[aria-pressed="true"]')->text());
    }

    public function testTheStatisticsOfAFeedThatTheAccountDoesNotFollowStayHidden(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07 12:00:00'));
        FakeAtProtoNetwork::makeUnreachable('other.fake.test');
        self::addArticles('https://other.fake.test/feed.xml', count: 2, from: '2026-12-06 10:00:00');
        $this->signInAndFollow();

        $render = $this
            ->createLiveComponent(
                'FeedStatistics',
                ['feed' => self::feedAddress('https://other.fake.test/feed.xml')->recordKey()],
                $this->client,
            )
            ->render()
            ->crawler();

        static::assertCount(0, $render->filter('[data-test="statistics-summary"]'));
        static::assertCount(0, $render->filter('[data-test="section"]'));
    }

    public function testASectionOfLessThanOnePercentSaysSo(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07 12:00:00'));
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        self::addArticles(self::BLOG, count: 1, from: '2026-12-01 10:00:00');
        // Of 1,000 articles, 2 in a section, 0.2 %, and 5 in another, 0.5 %, which ICU would round down to 0 %.
        $connection = self::service(Connection::class);
        $connection->executeStatement('UPDATE feed_day SET article_count = 1000');
        $connection->executeStatement("UPDATE feed_section SET article_count = 1000 WHERE path = ''");
        $connection->executeStatement(<<<'SQL'
            INSERT INTO feed_section (feed_id, site, path, article_count, first_published_at)
            SELECT feed_id, 'blog.fake.test', '/a/', 2, '2026-12-01 10:00:00' FROM feed
            UNION ALL SELECT feed_id, 'blog.fake.test', '/b/', 5, '2026-12-01 10:00:00' FROM feed
            SQL);
        $this->signInAndFollow();

        $render = $this->statistics(self::BLOG);

        static::assertSame('/a/ less than 1% 2 articles 0.3 a day', $render->filter('[data-section="/a/"]')->text());
        static::assertSame('/b/ 1% 5 articles 0.7 a day', $render->filter('[data-section="/b/"]')->text());
    }

    public function testTwoAccountsThatFollowAFeedSeeTheSameStatistics(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07 12:00:00'));
        self::follow(self::BLOG, title: 'The Blog');
        FakeRepository::put(
            FakeAtProtoNetwork::BOB_DID,
            Subscription::COLLECTION,
            self::feedAddress(self::BLOG)->recordKey(),
            [
                'feedUrl' => self::BLOG,
                'title' => 'Blog of Bob',
                'createdAt' => '2026-12-01T10:00:00.000Z',
            ],
        );
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        self::addArticles(self::BLOG, count: 30, from: '2026-11-20 10:00:00');
        $this->signInAndFollow();
        $alice = $this->statistics(self::BLOG)->filter('[data-test="feed-statistics"]')->text();
        $aliceReadings = $this->statistics(self::BLOG)->filter('[data-test="readings"]')->text();

        $this->client->getCookieJar()->clear();
        $this->client->followRedirects(false);
        self::answer(
            $this->client,
            self::submitHandle($this->client, FakeAtProtoNetwork::BOB),
            FakeAtProtoNetwork::BOB_DID,
        );

        static::assertStringContainsString('30 articles', $alice);
        static::assertStringContainsString('1 failed reading, unreachable', $aliceReadings);
        static::assertSame($alice, $this->statistics(self::BLOG)->filter('[data-test="feed-statistics"]')->text());
        static::assertSame($aliceReadings, $this->statistics(self::BLOG)->filter('[data-test="readings"]')->text());
    }

    public function testTheNumbersOfTheStatisticsFollowTheLanguageOfTheSite(): void
    {
        $translator = self::service(TranslatorInterface::class);
        $since = new \DateTimeImmutable('2026-11-03');

        static::assertSame('8,4 articles par jour depuis le 3 nov. 2026', $translator->trans(
            'statistics.summary.rate',
            ['rate' => 8.4, 'since' => $since],
            locale: 'fr',
        ));
        static::assertSame('1,5 article par jour depuis le 3 nov. 2026', $translator->trans(
            'statistics.summary.rate',
            ['rate' => 1.5, 'since' => $since],
            locale: 'fr',
        ));
        static::assertSame('8.4 articles a day since Nov 3, 2026', $translator->trans(
            'statistics.summary.rate',
            ['rate' => 8.4, 'since' => $since],
            locale: 'en',
        ));
        static::assertSame("1\u{202F}284 articles", $translator->trans(
            'statistics.articles',
            ['count' => 1284],
            locale: 'fr',
        ));
    }

    private function statistics(string $feed): Crawler
    {
        return $this
            ->createLiveComponent('FeedStatistics', ['feed' => self::feedAddress($feed)->recordKey()], $this->client)
            ->render()
            ->crawler();
    }
}
