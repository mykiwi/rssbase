<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\Entity\Feed;
use App\Feed\FailureCause;
use App\Feed\FeedFailure;
use App\Feed\ReadingFailure;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeSentryTransport;
use App\Tests\Fake\FakeWeb;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SearchFeedAddressTest extends KernelTestCase
{
    use SearchesTheSite;

    public function testTheSiteIsSearchedAfterThreeDaysOfFailuresThenOnceAWeek(): void
    {
        FakeSentryTransport::reset();
        $this->readThenLose(['https://blog.fake.test/a']);
        $this->announce('https://blog.fake.test/new.xml');

        $this->clock->sleep(3600);
        $this->refresh();
        $this->clock->sleep((3 * 86_400) - 600);
        $this->refresh();
        static::assertSame([null, null], $this->suggestion());

        $this->clock->sleep(600);
        $this->refresh();
        static::assertSame(['https://blog.fake.test/new.xml', '2026-11-28 13:00:00'], $this->suggestion());

        $this->announce('https://blog.fake.test/newer.xml');
        $this->clock->sleep((7 * 86_400) - 600);
        $this->refresh();
        static::assertSame(['https://blog.fake.test/new.xml', '2026-11-28 13:00:00'], $this->suggestion());

        $this->clock->sleep(600);
        $this->refresh();
        \Sentry\traceMetrics()->flush();

        static::assertSame(['https://blog.fake.test/newer.xml', '2026-12-05 13:00:00'], $this->suggestion());
        static::assertSame(2, FakeSentryTransport::counter('feed.address_search', ['result' => 'found']));
    }

    public function testASearchThatFindsNothingKeepsNoSuggestionAndCountsAsNone(): void
    {
        FakeSentryTransport::reset();
        $this->readThenLose(['https://blog.fake.test/a']);
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');

        $this->clock->sleep(3600);
        $this->refresh();
        $this->clock->sleep(3 * 86_400);
        $this->refresh();
        \Sentry\traceMetrics()->flush();

        static::assertSame([null, '2026-11-28 13:00:00'], $this->suggestion());
        static::assertSame(1, FakeSentryTransport::counter('feed.address_search', ['result' => 'none']));
    }

    public function testAnAddressRefusedAsPrivateIsNeverSearchedAround(): void
    {
        $now = new \DateTimeImmutable('2026-11-25 12:00:00');
        $feed = new Feed('key', 'http://10.0.0.1/feed.xml', $now);
        $feed->failed(new ReadingFailure(FeedFailure::Unreachable, FailureCause::Blocked), $now);

        static::assertFalse($feed->needsAddressSearch($now->modify('+4 days')));
    }

    private function announce(string $feed): void
    {
        FakeWeb::page(self::SITE, ['My Blog' => $feed]);
        FakeWeb::feed($feed, title: 'My Blog', items: [self::item('https://blog.fake.test/a')]);
    }

    /**
     * @return array{mixed, mixed} the address suggested and the date of the last search
     */
    private function suggestion(): array
    {
        return [$this->feed()['suggested_url'], $this->feed()['address_searched_at']];
    }
}
