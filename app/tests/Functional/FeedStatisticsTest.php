<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Article\ListCursor;
use App\AtProto\Identity\Did;
use App\Repository\MovedFeedRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The statistics of a feed on its first page, with the addresses of the articles of a real feed of Ouest-France.
 */
final class FeedStatisticsTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GetsServices;
    use InteractsWithLiveComponents;
    use SignsInToRead;

    private const string OUEST_FRANCE = 'https://www.ouest-france.fr/rss/une';
    private const string UTM = '?utm_source=fluxpublicactu&utm_medium=fluxrss&utm_campaign=banquedecontenu';

    public function testTheFirstPageOfAFeedSummarizesItsRhythmAndFoldsItsStatistics(): void
    {
        $this->readOuestFrance();

        $this->client->request('GET', self::feedPage(self::OUEST_FRANCE));

        self::assertSelectorTextSame(
            '[data-test="statistics-summary"]',
            text: '3.3 articles a day since Dec 5, 2026 10 articles',
        );
        $statistics = $this->client->getCrawler()->filter('[data-test="statistics"]');
        static::assertNull($statistics->attr('open'));
        static::assertSame(
            [
                'Dec 4, 2026: before the first article',
                '2 articles on Dec 5, 2026',
                '4 articles on Dec 6, 2026',
                '4 articles on Dec 7, 2026',
            ],
            \array_slice(self::dayLabels($statistics), offset: -4),
        );
        static::assertSame([], $statistics->filter('[data-test="calendar-periods"]')->each(static fn(): bool => true));
    }

    public function testTheSectionsOfAFeedComeFromTheAddressesOfItsArticles(): void
    {
        $this->readOuestFrance();

        $this->client->request('GET', self::feedPage(self::OUEST_FRANCE));

        $sections = $this->client->getCrawler()->filter('[data-test="sections"]');
        static::assertSame(
            ['/societe/', '/sport/', '/economie/', ''],
            $sections
                ->children('ul')
                ->children('li')
                ->each(static fn(Crawler $line): string => (string) $line->attr('data-section')),
        );
        static::assertSame(
            [
                '/societe/',
                '/societe/faits-divers/',
                '/sport/',
                '/sport/football/',
                '/sport/football/ligue-1/',
                '/economie/',
                '',
            ],
            $sections
                ->filter('[data-test="section"]')
                ->each(static fn(Crawler $line): string => (string) $line->attr('data-section')),
        );
        static::assertSame(
            '/sport/ 30% 3 articles 1.5 a day',
            $sections->filter('[data-section="/sport/"] > details > summary')->text(),
        );
        static::assertSame('No section 20% 2 articles', $sections->filter('[data-section=""]')->text());
    }

    /**
     * The first page is the one of the newest articles, also when "Newer" leads back to it.
     */
    public function testOnlyTheFirstPageOfAFeedShowsItsStatistics(): void
    {
        $this->readOuestFrance();
        $cursor = new ListCursor(new \DateTimeImmutable('2026-12-06 12:00:00'), Uuid::v7());

        $this->client->request('GET', self::feedPage(self::OUEST_FRANCE) . '?before=' . $cursor->__toString());
        self::assertSelectorNotExists('[data-test="statistics-summary"]');
        self::assertSelectorExists('[data-test="article"]');

        $this->client->request('GET', self::feedPage(self::OUEST_FRANCE) . '?after=' . $cursor->__toString());
        self::assertSelectorExists('[data-test="statistics-summary"]');
        self::assertSelectorNotExists('[data-test="newer"]');

        $this->client->request('GET', '/feeds');
        self::assertSelectorNotExists('[data-test="statistics-summary"]');
        self::assertSelectorExists('[data-test="article"]');
    }

    public function testAFeedWithoutArticlesHasNoStatistics(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07 12:00:00'));
        self::follow(self::BLOG, title: 'The Blog');
        FakeWeb::feed(self::BLOG, title: 'Blog', items: []);
        $this->signInAndFollow();

        $this->client->request('GET', self::feedPage(self::BLOG));

        self::assertSelectorExists('[data-test="feed-statistics"]');
        self::assertSelectorNotExists('[data-test="statistics-summary"]');
    }

    public function testAFeedThatNoLongerAnswersKeepsItsStatistics(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07 12:00:00'));
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        self::addArticles(self::BLOG, count: 48, from: '2026-12-04 00:00:00');
        $this->signInAndFollow();

        $this->client->request('GET', self::feedPage(self::BLOG));

        self::assertSelectorTextSame(
            '[data-test="statistics-summary"]',
            text: '12.0 articles a day since Dec 4, 2026 48 articles',
        );
    }

    public function testTheStatisticsOfAFeedThatMovedCountOnlyItsNewAddress(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07 12:00:00'));
        self::follow(self::NEWS, title: 'News');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        FakeAtProtoNetwork::makeUnreachable('news.fake.test');
        self::addArticles(self::BLOG, count: 3, from: '2026-12-01 10:00:00', prefix: 'Old');
        self::addArticles(self::NEWS, count: 2, from: '2026-12-06 10:00:00', prefix: 'New');
        $this->signInAndFollow();
        self::service(MovedFeedRepository::class)
            ->record(
                Did::fromString(FakeAtProtoNetwork::ALICE_DID),
                self::feedAddress(self::BLOG)->recordKey(),
                self::feedAddress(self::NEWS)->recordKey(),
                new \DateTimeImmutable('2026-12-06 09:00:00'),
            );

        $this->client->request('GET', self::feedPage(self::NEWS));

        self::assertSelectorCount(5, '[data-test="article"]');
        self::assertSelectorTextSame(
            '[data-test="statistics-summary"]',
            text: '1.0 articles a day since Dec 6, 2026 2 articles',
        );
    }

    /**
     * Alice follows Ouest-France, whose reading at her sign-in brings 10 articles of 3 days, in 3 sections that hold
     * more than one article, /societe/, /sport/ and /economie/, and 2 articles of sections of a single one.
     */
    private function readOuestFrance(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-07 12:00:00'));
        self::follow(self::OUEST_FRANCE, title: 'Ouest-France');
        FakeWeb::feed(self::OUEST_FRANCE, title: 'Ouest France.fr', site: 'https://www.ouest-france.fr/', items: [
            self::item(
                'sport/football/ligue-1/droits-tv-de-la-ligue-1-bein-sports-et-disney-ont-rehausse-leur-offre-0c8374bc-f240-11f1-bc2f-c3f38f7e51a5',
                'Mon, 07 Dec 2026 09:10:00 GMT',
            ),
            self::item(
                'societe/faits-divers/un-pompier-de-16-ans-et-demi-meurt-en-service-dans-loise-6e8dc91c-f247-11f1-92a4-d1a3d49e8576',
                'Mon, 07 Dec 2026 08:00:00 GMT',
            ),
            self::item(
                'societe/faits-divers/le-corps-sans-vie-dun-homme-decouvert-dans-une-tente-a-nantes-475a4490-f244-11f1-92a4-d1a3d49e8576',
                'Mon, 07 Dec 2026 07:30:00 GMT',
            ),
            self::item(
                'economie/entreprises/bollore/le-milliardaire-vincent-bollore-gifle-au-tribunal-de-paris-f7c6ebbc-f235-11f1-bc2f-c3f38f7e51a5',
                'Mon, 07 Dec 2026 06:00:00 GMT',
            ),
            self::item(
                'sport/football/ligue-1/le-psg-simpose-a-lyon-et-reprend-la-tete-de-la-ligue-1-1a2b3c4d-f1f0-11f1-bc2f-c3f38f7e51a5',
                'Sun, 06 Dec 2026 21:00:00 GMT',
            ),
            self::item(
                'sport/tennis-de-table/felix-lebrun-remporte-les-finales-wtt-a-hong-kong-3c4d5e6f-f1e8-11f1-92a4-d1a3d49e8576',
                'Sun, 06 Dec 2026 18:00:00 GMT',
            ),
            self::item(
                'societe/justice/homme-battu-a-mort-lavocat-general-requiert-25-annees-de-reclusion-cf1dd04e-f22c-11f1-bc2f-c3f38f7e51a5',
                'Sun, 06 Dec 2026 15:00:00 GMT',
            ),
            self::item(
                'europe/allemagne/allemagne-un-elu-de-lafd-expulse-dune-piscine-naturiste-cfd7798a-f237-11f1-bc2f-c3f38f7e51a5',
                'Sun, 06 Dec 2026 12:00:00 GMT',
            ),
            self::item(
                'economie/budget/rsa-allocations-familiales-apl-les-dates-de-versement-des-aides-de-la-caf-en-2027-27fd04ea-ed83-11f1-a537-0ce2713191ee',
                'Sat, 05 Dec 2026 10:00:00 GMT',
            ),
            self::item(
                'faits-divers/affaire-gregory/lex-journaliste-marie-france-bezzina-condamnee-pour-diffamation-a7c46a1a-f224-11f1-92a4-d1a3d49e8576',
                'Sat, 05 Dec 2026 09:00:00 GMT',
            ),
        ]);
        $this->signInAndFollow();
    }

    /**
     * @return array<string, string>
     */
    private static function item(string $path, string $date): array
    {
        $link = 'https://www.ouest-france.fr/' . $path . self::UTM;

        return ['guid' => $link, 'title' => $path, 'link' => $link, 'pubDate' => $date];
    }

    /**
     * @return list<string> what each day of the calendar says, in order
     */
    private static function dayLabels(Crawler $statistics): array
    {
        $days = [];
        $statistics
            ->filter('[data-test="activity-grid"] td[data-date]')
            ->each(static function (Crawler $day) use (&$days): void {
                $days[] = $day;
            });
        usort($days, static fn(Crawler $a, Crawler $b): int => strcmp(
            (string) $a->attr('data-date'),
            (string) $b->attr('data-date'),
        ));

        return array_map(static fn(Crawler $day): string => (string) $day->attr('aria-label'), $days);
    }

    private static function feedPage(string $feed): string
    {
        return '/feeds/' . self::feedAddress($feed)->recordKey();
    }
}
