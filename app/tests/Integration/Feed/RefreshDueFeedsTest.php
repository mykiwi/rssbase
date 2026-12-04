<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Feed\FeedAddress;
use App\Feed\Refresh\RefreshDueFeeds;
use App\Feed\Refresh\RefreshDueFeedsHandler;
use App\Metrics\RecordGauges;
use App\Metrics\RecordGaugesHandler;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountRepository;
use App\Repository\FeedRepository;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeSentryTransport;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class RefreshDueFeedsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use GetsServices;
    use ResetsTheReading;

    /**
     * Accounts of this test alone.
     */
    private const string READER = 'did:plc:duereader4567abcdefghijk';
    private const string ABSENT = 'did:plc:dueabsent4567abcdefghijk';

    private Connection $connection;

    private ClockInterface $clock;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->clock = self::mockTime(new \DateTimeImmutable('2026-11-25 12:00:00'));
        $this->connection = self::service(Connection::class);
        self::resetTheReading();
        $this->connection->executeStatement('DELETE FROM account WHERE did IN (?, ?)', [self::READER, self::ABSENT]);

        foreach ([self::READER, self::ABSENT] as $did) {
            self::service(AccountRepository::class)
                ->recordLogin(Did::fromString($did), Handle::fromString('a.fake.test'));
        }
    }

    public function testOnlyTheDueFeedsOfAnAccountThatCameBackAreRead(): void
    {
        $this->visit(self::ABSENT, ['https://absent.fake.test/feed.xml']);
        $this->clock->sleep(31 * 86_400);
        $this->visit(self::READER, ['https://read.fake.test/feed.xml', 'https://later.fake.test/feed.xml']);
        $this->connection->executeStatement(
            "UPDATE feed SET next_fetch_at = '2026-12-26 14:00:00' WHERE url = 'https://later.fake.test/feed.xml'",
        );
        FakeWeb::feed('https://read.fake.test/feed.xml', title: 'Read', items: [['guid' => 'a', 'title' => 'A']]);

        $this->beat();

        static::assertSame(['GET https://read.fake.test/feed.xml'], self::feedRequests());
        static::assertSame(1, $this->connection->fetchOne('SELECT COUNT(*) FROM article'));
    }

    /**
     * The queue may hold the reading for a while: the next beats leave the feed to it.
     */
    public function testAFeedTakenByABeatIsNotTakenByTheNextOne(): void
    {
        $this->visit(self::READER, ['https://slow.fake.test/feed.xml']);
        $feeds = self::service(FeedRepository::class);
        $since = $this->clock->now()->modify('-30 days');

        $first = $feeds->takeDue($this->clock->now(), $since, limit: 10);
        $this->clock->sleep(60);
        $second = $feeds->takeDue($this->clock->now(), $since, limit: 10);

        static::assertCount(1, $first);
        static::assertSame([], $second);
        static::assertSame('2026-11-25 13:00:00', $this->connection->fetchOne('SELECT next_fetch_at FROM feed'));
    }

    public function testTheIndexOfAnAccountAbsentFor30DaysIsRemovedWithItsPrivateFeeds(): void
    {
        $this->visit(self::ABSENT, ['https://absent.fake.test/feed.xml?token=s3cr3t'], Place::Space);
        $this->visit(self::READER, ['https://read.fake.test/feed.xml']);
        $this->clock->sleep((30 * 86_400) + 1);
        self::service(AccountRepository::class)->recordVisit(Did::fromString(self::READER), $this->clock->now());

        $this->beat();

        static::assertSame(
            [self::READER],
            $this->connection->fetchFirstColumn(
                'SELECT account.did FROM account_feed JOIN account ON account.account_id = account_feed.account_id',
            ),
        );
        static::assertSame(
            ['https://read.fake.test/feed.xml'],
            $this->connection->fetchFirstColumn('SELECT url FROM feed'),
        );
    }

    /**
     * The tests read the feeds within the beat. In production, the worker reads them after it, and the gauges count
     * them at the next minute.
     */
    public function testTheGaugesCountTheFeedsReadByTheStateOfTheirLastReading(): void
    {
        $this->visit(self::ABSENT, ['https://absent.fake.test/feed.xml']);
        $this->clock->sleep(31 * 86_400);
        $this->visit(self::READER, ['https://read.fake.test/feed.xml', 'https://down.fake.test/feed.xml']);
        FakeWeb::feed('https://read.fake.test/feed.xml', title: 'Read', items: [['guid' => 'a', 'title' => 'A']]);
        FakeAtProtoNetwork::makeUnreachable('down.fake.test');
        FakeSentryTransport::reset();

        $this->beat();
        self::service(RecordGaugesHandler::class)(new RecordGauges());
        \Sentry\traceMetrics()->flush();

        static::assertSame(
            ['ok' => 1, 'unreachable' => 1, 'unreadable' => 0, 'not_found' => 0],
            array_map(
                static fn(string $state): int|float|null => FakeSentryTransport::gauge('feed.count', [
                    'state' => $state,
                ]),
                [
                    'ok' => 'ok',
                    'unreachable' => 'unreachable',
                    'unreadable' => 'unreadable',
                    'not_found' => 'not_found',
                ],
            ),
        );
    }

    /**
     * A visit as FollowedFeeds records it, without reading the feeds at once.
     *
     * @param list<string> $feeds
     */
    private function visit(string $did, array $feeds, Place $place = Place::Repository): void
    {
        $now = $this->clock->now();
        self::service(AccountRepository::class)->recordVisit(Did::fromString($did), $now);
        self::service(AccountFeedRepository::class)
            ->follow(
                Did::fromString($did),
                array_map(
                    static fn(string $feed): Subscription => new Subscription(
                        FeedAddress::tryFrom($feed) ?? throw new \LogicException(),
                        null,
                        null,
                        $now,
                        Copies::one($place, key: 'key'),
                    ),
                    $feeds,
                ),
                [Place::Repository],
                $now,
            );
    }

    private function beat(): void
    {
        self::service(RefreshDueFeedsHandler::class)(new RefreshDueFeeds());
    }

    /**
     * @return list<string>
     */
    private static function feedRequests(): array
    {
        return array_values(array_filter(FakeAtProtoNetwork::requests(), static fn(
            string $request,
        ): bool => str_ends_with($request, '/feed.xml')));
    }
}
