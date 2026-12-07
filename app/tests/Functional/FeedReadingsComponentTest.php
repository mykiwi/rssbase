<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedFailure;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The history of the readings in the live component of the statistics: the choice of a year, a feed that the account
 * does not follow, and the language of the site.
 */
final class FeedReadingsComponentTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CountsReadings;
    use GetsServices;
    use InteractsWithLiveComponents;
    use SignsInToRead;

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
}
