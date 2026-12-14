<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Article\ReadState;
use App\AtProto\Identity\Did;
use App\Feed\FeedAddress;
use App\Repository\AccountFeedRows;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * What "Subscriptions" says of the feeds as a whole: the line of totals, "Overview" and the silent feeds, for an
 * account without categories.
 */
final class SubscriptionsOverviewTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GetsServices;
    use InteractsWithLiveComponents;
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        $this->signIn();
        $this->client->followRedirects();
    }

    public function testTheTotalsCountTheFeedsByVisibilityTheUnreadArticlesAndEachArticleReceivedIn30DaysOnce(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-14 09:00:00'));
        $this->follow('A', [
            'A1' => 'Thu, 10 Dec 2026 09:00:00 GMT',
            'A2' => 'Sat, 12 Dec 2026 09:00:00 GMT',
            'Shared' => 'Sun, 13 Dec 2026 09:00:00 GMT',
        ]);
        $this->follow('B', ['B old' => 'Sun, 01 Nov 2026 09:00:00 GMT', 'B1' => 'Tue, 01 Dec 2026 09:00:00 GMT']);
        $this->follow('Down', ['Down 1' => 'Tue, 01 Dec 2026 09:00:00 GMT']);
        $this->follow(
            'C',
            ['On C' => 'Sun, 13 Dec 2026 10:00:00 GMT'],
            ['On C' => 'https://a.fake.test/shared'],
            FakeSpaces::put(...),
        );
        $this->follow('D', [], put: FakeSpaces::put(...));
        FakeAtProtoNetwork::makeUnreachable('down.fake.test');

        $this->client->request('GET', uri: '/subscriptions');

        static::assertSame(
            ['5 feeds (3 public, 2 private)', '1 failing', '5 unread', '4 articles received in 30 days'],
            $this->texts('[data-test="subscription-totals"] li'),
        );
        // The header renders before the list brings the index up to date: it counts the feeds of the last visit.
        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorTextSame('[data-test="totals-unread"]', text: '5 unread');
        self::assertSelectorTextSame('[data-test="unread-count"] [aria-hidden="true"]', text: '5');
        $this->client->clickLink('1 failing');
        self::assertSelectorTextSame('[data-test="filter-failing"][aria-current="page"]', text: 'Failing (1)');
    }

    public function testAnAccountWithoutFeedsSeesNeitherTheTotalsNorOverview(): void
    {
        $this->client->request('GET', uri: '/subscriptions');

        self::assertSelectorExists('[data-test="feeds-empty"]');
        self::assertSelectorNotExists('[data-test="subscription-totals"]');
        self::assertSelectorNotExists('[data-test="overview"]');
    }

    public function testASessionWithoutTheLibraryCountsTheFeedsThatItsListShows(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-14 09:00:00'));
        $this->follow('Public', ['Public 1' => 'Thu, 10 Dec 2026 09:00:00 GMT']);
        $this->follow('Secret', ['Secret 1' => 'Mon, 10 Aug 2026 09:00:00 GMT'], put: FakeSpaces::put(...));
        $this->client->request('GET', uri: '/subscriptions');
        static::assertSame(
            ['2 feeds (1 public, 1 private)', '1 silent', '2 unread', '1 article received in 30 days'],
            $this->texts('[data-test="subscription-totals"] li'),
        );

        FakeAuthorizationServer::grantOnly('atproto repo:io.rssbase.feed.subscription');
        $this->client->restart();
        $this->client->followRedirects(false);
        $this->signIn();
        $this->client->followRedirects();
        // An index that still holds the private feed, as when the provider refused the permission of the library.
        $secret = FeedAddress::tryFrom('https://secret.fake.test/feed.xml') ?? throw new \LogicException();
        self::service(AccountFeedRows::class)
            ->addImported(
                Did::fromString(FakeAtProtoNetwork::ALICE_DID),
                [new Subscription(
                    $secret,
                    'Secret',
                    null,
                    new \DateTimeImmutable('2026-09-01'),
                    Copies::one(Place::Space, $secret->recordKey()),
                )],
                new \DateTimeImmutable(),
            );
        $this->client->request('GET', uri: '/subscriptions');

        self::assertSelectorExists('[data-test="library-missing"]');
        static::assertSame(['Public'], $this->texts('[data-test="feed-title"]'));
        static::assertSame(
            ['1 feed (1 public, 0 private)', '2 unread', '1 article received in 30 days'],
            $this->texts('[data-test="subscription-totals"] li'),
        );
    }

    public function testOverviewOpensOnTheFeedsThatBroughtTheMostAndTheirShareReadGrowsWithAPageMarkedRead(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-14 09:00:00'));
        $this->follow('A', [
            'A1' => 'Thu, 10 Dec 2026 09:00:00 GMT',
            'A2' => 'Sat, 12 Dec 2026 09:00:00 GMT',
            'Shared' => 'Sun, 13 Dec 2026 09:00:00 GMT',
        ]);
        $this->follow('C', ['On C' => 'Sun, 13 Dec 2026 10:00:00 GMT'], ['On C' => 'https://a.fake.test/shared']);
        $this->follow('B', ['B old' => 'Sun, 01 Nov 2026 09:00:00 GMT', 'B1' => 'Tue, 01 Dec 2026 09:00:00 GMT']);
        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorNotExists('[data-test="overview"][open]');
        self::assertSelectorExists('[data-test="overview"] [data-test="overview-loading"]');
        self::assertSelectorNotExists('[data-test="overview-feed"]');
        $overview = $this->createLiveComponent('FeedsOverview', client: $this->client);
        static::assertSame(
            ['A: 0 read of 3', 'B: 0 read of 1', 'C: 0 read of 1'],
            self::bars($overview->render()->crawler()),
        );

        self::service(ReadState::class)
            ->markRead(
                Did::fromString(FakeAtProtoNetwork::ALICE_DID),
                array_map(static fn(mixed $id): Uuid => Uuid::fromBinary(
                    \is_string($id) ? $id : '',
                ), self::service(Connection::class)->fetchFirstColumn("SELECT article_id FROM article WHERE title IN ('A1', 'A2', 'Shared')")),
            );

        static::assertSame(
            ['A: 3 read of 3', 'B: 0 read of 1', 'C: 1 read of 1'],
            self::bars($this->createLiveComponent('FeedsOverview', client: $this->client)->render()->crawler()),
        );
    }

    public function testOverviewSaysSoWhenNoArticleCameIn30Days(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-14 09:00:00'));
        $this->follow('B', ['B old' => 'Sun, 01 Nov 2026 09:00:00 GMT']);
        $this->client->request('GET', uri: '/subscriptions');

        $render = $this->createLiveComponent('FeedsOverview', client: $this->client)->render()->crawler();

        static::assertSame(
            'No articles received in the last 30 days.',
            $render->filter('[data-test="overview-empty"]')->text(),
        );
        static::assertCount(0, $render->filter('[data-test="overview-feed"]'));
    }

    public function testSilentKeepsTheFeedsThatAnswerWithoutAnArticleFor3MonthsButNotAFailingOne(): void
    {
        $clock = self::mockTime(new \DateTimeImmutable('2026-09-01 09:00:00'));
        $this->follow('Old', ['Old 1' => 'Mon, 10 Aug 2026 09:00:00 GMT']);
        $this->follow('Empty', []);
        $this->follow('Fine', ['Fine 1' => 'Thu, 10 Dec 2026 09:00:00 GMT']);
        $this->follow('Down', ['Down 1' => 'Thu, 20 Aug 2026 09:00:00 GMT']);
        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorNotExists('[data-test="subscriptions-filter"]');
        self::assertSelectorNotExists('[data-test="totals-silent"]');

        $clock->sleep(104 * 86_400);
        FakeAtProtoNetwork::makeUnreachable('down.fake.test');
        $this->client->request('GET', uri: '/subscriptions');
        static::assertSame(['All', 'Failing (1)', 'Silent (2)'], $this->texts('[data-test="subscriptions-filter"] a'));
        static::assertSame(
            ['Empty' => 'No articles', 'Old' => 'No articles since August 10, 2026'],
            $this->silentLines(),
        );

        $this->client->clickLink('2 silent');

        self::assertSelectorTextSame('[data-test="filter-silent"][aria-current="page"]', text: 'Silent (2)');
        self::assertSelectorNotExists('[data-test="filter-all"][aria-current="page"]');
        static::assertSame(['Empty', 'Old'], $this->texts('[data-test="feed-title"]'));
    }

    /**
     * Alice follows the feed of https://<title>.fake.test/, which publishes these entries, each at the address of its
     * title on the site unless $links gives another one.
     *
     * @param array<string, string>                                     $entries the date of each entry, by its title
     * @param array<string, string>                                     $links   by title
     * @param ?\Closure(string, string, string, array<string, mixed>): void $put     FakeSpaces::put(...) for a private
     *                                                                           subscription
     */
    private function follow(string $title, array $entries, array $links = [], ?\Closure $put = null): void
    {
        $site = 'https://' . strtolower($title) . '.fake.test/';
        $address = FeedAddress::tryFrom("{$site}feed.xml") ?? throw new \LogicException();
        $items = [];
        foreach ($entries as $entry => $date) {
            $items[] = [
                'guid' => $entry,
                'title' => $entry,
                'link' => $links[$entry] ?? $site . strtolower(str_replace(' ', replace: '-', subject: $entry)),
                'pubDate' => $date,
            ];
        }
        FakeWeb::feed($address->value, title: $title, items: $items, site: $site);
        ($put ?? FakeRepository::put(...))(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            $address->recordKey(),
            [
                'feedUrl' => $address->value,
                'title' => $title,
                'createdAt' => '2026-09-01T08:00:00.000Z',
            ],
        );
    }

    /**
     * @return array<string, string> what the line of each silent feed says, by its title
     */
    private function silentLines(): array
    {
        $lines = [];
        $this->client
            ->getCrawler()
            ->filter('[data-test="feed"]')
            ->each(static function (Crawler $line) use (&$lines): void {
                $silent = $line->filter('[data-test="feed-silent"]');
                if ($silent->count() > 0) {
                    $lines[$line->filter('[data-test="feed-title"]')->text()] = $silent->text();
                }
            });
        ksort($lines);

        return $lines;
    }

    /**
     * @return list<string> the title of each feed of "Overview", with what its bar says
     */
    private static function bars(Crawler $overview): array
    {
        return $overview
            ->filter('[data-test="overview-feed"]')
            ->each(static fn(Crawler $feed): string => \sprintf(
                '%s: %s',
                $feed->filter('[data-test="overview-title"]')->text(),
                $feed->filter('[data-test="overview-read"]')->text(),
            ));
    }

    /**
     * @return list<string>
     */
    private function texts(string $selector): array
    {
        return $this->client
            ->getCrawler()
            ->filter($selector)
            ->each(static fn(Crawler $node): string => $node->text());
    }
}
