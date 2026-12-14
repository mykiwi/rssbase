<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Article\ReadState;
use App\AtProto\Identity\Did;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * "Overview" of "Subscriptions", rendered through its live route: the feeds that brought the most articles in 30 days
 * and their share read.
 */
final class FeedsOverviewComponentTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use FollowsPublishingFeeds;
    use GetsServices;
    use InteractsWithLiveComponents;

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
}
