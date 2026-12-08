<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Feed\FailureCause;
use App\Feed\FeedAddress;
use App\Feed\FeedFailure;
use App\Feed\ReadingFailure;
use App\Feed\Refresh\ForgottenFeeds;
use App\Feed\Refresh\RefreshFeeds;
use App\Feed\Refresh\RefreshFeedsHandler;
use App\Repository\FeedReadingRepository;
use App\Repository\FeedRepository;
use App\Subscription\Import\FirstReading;
use App\Subscription\Import\ImportChoice;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\Feed\RefreshesTheFeed;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Each reading of a feed counts in the row of its day in UTC, by its result: the history of the readings that its page
 * shows.
 */
final class FeedReadingRepositoryTest extends KernelTestCase
{
    use RefreshesTheFeed;

    public function testEachReadingCountsInTheRowOfItsDayByItsResult(): void
    {
        FakeWeb::feed(self::FEED, title: 'Blog', items: [['guid' => 'a', 'title' => 'A']], headers: ['etag' => '"v1"']);
        $this->refresh();
        FakeAtProtoNetwork::publish(self::FEED, body: '', status: 304, contentType: 'text/html');
        $this->clock->sleep(3601);
        $this->refresh();
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $this->clock->sleep(3601);
        $this->refresh();
        FakeAtProtoNetwork::reset();
        FakeAtProtoNetwork::publish(self::FEED, body: '', status: 410, contentType: 'text/html');
        $this->clock->sleep(7201);
        $this->refresh();

        static::assertSame([self::day('2026-11-25', readings: 4, unreachable: 1, notFound: 1)], $this->days());
    }

    public function testTheDaysAreDaysInUtc(): void
    {
        $this->clock = self::mockTime(new \DateTimeImmutable('2026-11-25T23:59:00Z'));
        FakeWeb::feed(self::FEED, title: 'Blog', items: [['guid' => 'a', 'title' => 'A']]);
        $this->refresh();
        $this->clock->sleep(360);
        FakeWeb::page(self::FEED);
        $this->refresh();

        static::assertSame(
            [self::day('2026-11-25', readings: 1), self::day('2026-11-26', readings: 1, unreadable: 1)],
            $this->days(),
        );
    }

    public function testAReadingLeftOutAsRecentDoesNotCount(): void
    {
        FakeWeb::feed(self::FEED, title: 'Blog', items: [['guid' => 'a', 'title' => 'A']]);
        $this->refresh();
        $this->clock->sleep(299);
        $this->refresh();

        static::assertSame([self::day('2026-11-25', readings: 1)], $this->days());
    }

    public function testTheOpeningOfAnImportedFeedCounts(): void
    {
        self::service(FirstReading::class)
            ->apply(
                self::address(),
                ImportChoice::Public,
                new ReadingFailure(FeedFailure::Unreachable, FailureCause::Dns),
            );

        static::assertSame([self::day('2026-11-25', readings: 1, unreachable: 1)], $this->days());
    }

    public function testTheHistoryOfAForgottenFeedLeavesWithItAndThatOfTheOtherFeedsStays(): void
    {
        $other = FeedAddress::tryFrom('https://other.fake.test/feed.xml') ?? throw new \LogicException();
        self::service(FeedRepository::class)->addMissing([$other], $this->clock->now());
        FakeWeb::feed(self::FEED, title: 'Blog', items: [['guid' => 'a', 'title' => 'A']]);
        FakeWeb::feed($other->value, title: 'Other', items: [['guid' => 'b', 'title' => 'B']]);
        $this->refresh();
        self::service(RefreshFeedsHandler::class)(new RefreshFeeds([$other->recordKey()]));
        $this->connection->executeStatement('UPDATE feed SET was_private = 1 WHERE url = :url', ['url' => self::FEED]);

        self::service(ForgottenFeeds::class)->erase();

        static::assertSame([], $this->days());
        static::assertCount(1, self::service(FeedReadingRepository::class)->days($other->recordKey()));
    }

    /**
     * @return list<array{day: string, readings: int, unreachable: int, unreadable: int, not_found: int}>
     */
    private function days(): array
    {
        return self::service(FeedReadingRepository::class)->days(self::address()->recordKey());
    }

    /**
     * @return array{day: string, readings: int, unreachable: int, unreadable: int, not_found: int}
     */
    private static function day(
        string $day,
        int $readings,
        int $unreachable = 0,
        int $unreadable = 0,
        int $notFound = 0,
    ): array {
        return [
            'day' => $day,
            'readings' => $readings,
            'unreachable' => $unreachable,
            'unreadable' => $unreadable,
            'not_found' => $notFound,
        ];
    }
}
