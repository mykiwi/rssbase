<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\Feed\FeedAddress;
use App\Repository\FeedRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeSentryTransport;
use App\Tests\Fake\FakeWeb;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class FeedStateTest extends KernelTestCase
{
    use RefreshesTheFeed;

    public function testAFeedThatFailsIsReadLessOftenAndRecoversAtItsNextReading(): void
    {
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $this->refresh();
        static::assertSame(['unreachable', 1, '2026-11-25 13:00:00'], $this->failureState());

        $this->clock->sleep(3601);
        $this->refresh();
        static::assertSame(['unreachable', 2, '2026-11-25 15:00:01'], $this->failureState());

        FakeAtProtoNetwork::reset();
        FakeWeb::feed(self::FEED, title: 'Blog', items: [['guid' => 'a', 'title' => 'Back']]);
        $this->clock->sleep(7200);
        $this->refresh();

        static::assertSame([null, 0, '2026-11-25 16:00:01'], $this->failureState());
        static::assertSame('2026-11-25 15:00:01', $this->feed()['last_succeeded_at']);
    }

    public function testAnOutageStartsAtItsFirstFailedReadingAndEndsWithTheSuggestionAtTheNextOneThatSucceeds(): void
    {
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $this->refresh();
        $this->clock->sleep(3601);
        $this->refresh();
        static::assertSame('2026-11-25 12:00:00', $this->feed()['failing_since']);

        $feeds = self::service(FeedRepository::class);
        $feed = $feeds->findOneByKey(self::address()->recordKey()) ?? throw new \LogicException('No feed.');
        $feed->addressSearched(FeedAddress::tryFrom('https://blog.fake.test/feed'), $this->clock->now());
        $feeds->save($feed);
        FakeAtProtoNetwork::reset();
        FakeWeb::feed(self::FEED, title: 'Blog', items: [['guid' => 'a', 'title' => 'Back']]);
        $this->clock->sleep(7200);
        $this->refresh();

        static::assertSame([null, null, null], [
            $this->feed()['failing_since'],
            $this->feed()['suggested_url'],
            $this->feed()['address_searched_at'],
        ]);
    }

    public function testAFeedThatIsNoFeedIsUnreadableAndAFeedThatIsGoneIsNotFound(): void
    {
        FakeWeb::page(self::FEED);
        $this->refresh();
        static::assertSame('unreadable', $this->failureState()[0]);

        FakeAtProtoNetwork::publish(self::FEED, body: '', status: 410, contentType: 'text/html');
        $this->clock->sleep(3601);
        $this->refresh();
        static::assertSame('not_found', $this->failureState()[0]);
    }

    public function testAFailureKeepsItsCauseUntilAReadingSucceeds(): void
    {
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $this->refresh();
        static::assertSame('refused', $this->feed()['failure_cause']);

        FakeAtProtoNetwork::reset();
        FakeAtProtoNetwork::publish(self::FEED, body: '', status: 403, contentType: 'text/html');
        $this->clock->sleep(3601);
        $this->refresh();
        static::assertSame(['unreachable', '403'], [$this->feed()['failure'], $this->feed()['failure_cause']]);

        FakeWeb::page(self::FEED);
        $this->clock->sleep(7201);
        $this->refresh();
        static::assertSame(['unreadable', 'not_a_feed'], [$this->feed()['failure'], $this->feed()['failure_cause']]);

        FakeWeb::feed(self::FEED, title: 'Blog', items: [['guid' => 'a', 'title' => 'Back']]);
        $this->clock->sleep(14_401);
        $this->refresh();
        static::assertNull($this->feed()['failure_cause']);
    }

    public function testAFeedReadInTheLastFiveMinutesIsNotReadAgain(): void
    {
        FakeWeb::feed(self::FEED, title: 'Blog', items: [['guid' => 'a', 'title' => 'A']]);
        $this->refresh();
        $this->clock->sleep(299);

        $this->refresh();

        static::assertCount(1, array_keys(FakeAtProtoNetwork::requests(), 'GET ' . self::FEED, strict: true));
    }

    public function testAnUnchangedFeedIsAskedConditionallyAndKeepsItsArticles(): void
    {
        FakeWeb::feed(
            self::FEED,
            title: 'Blog',
            items: [['guid' => 'a', 'title' => 'A']],
            headers: [
                'last-modified' => 'Wed, 25 Nov 2026 11:00:00 GMT',
            ],
        );
        $this->refresh();
        FakeAtProtoNetwork::publish(self::FEED, body: '', status: 304, contentType: 'text/html');
        $this->clock->sleep(3601);

        $this->refresh();

        static::assertCount(1, $this->articles());
        static::assertSame('Wed, 25 Nov 2026 11:00:00 GMT', $this->feed()['last_modified']);
        static::assertSame('2026-11-25 13:00:01', $this->feed()['last_succeeded_at']);
        static::assertSame(1, $this->feed()['entry_count']);
    }

    public function testEachReadingCountsInTheMetricsOfSentryByItsResultWithItsNewArticlesAndItsRequests(): void
    {
        FakeSentryTransport::reset();
        FakeWeb::feed(
            self::FEED,
            title: 'Blog',
            items: [['guid' => 'a', 'title' => 'A'], ['guid' => 'b', 'title' => 'B']],
            headers: ['last-modified' => 'Wed, 25 Nov 2026 11:00:00 GMT'],
        );
        $this->refresh();
        FakeAtProtoNetwork::publish(self::FEED, body: '', status: 304, contentType: 'text/html');
        $this->clock->sleep(3601);
        $this->refresh();
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $this->clock->sleep(3601);

        $this->refresh();
        \Sentry\traceMetrics()->flush();

        static::assertSame(1, FakeSentryTransport::counter('feed.reading', ['result' => 'changed']));
        static::assertSame(1, FakeSentryTransport::counter('feed.reading', ['result' => 'unchanged']));
        static::assertSame(1, FakeSentryTransport::counter('feed.reading', ['result' => 'unreachable']));
        static::assertSame(2, FakeSentryTransport::counter('article.arrival'));
        static::assertSame(
            \count(FakeAtProtoNetwork::requests()),
            FakeSentryTransport::counter('http.client.request', ['client' => 'feed']),
        );
    }

    public function testAPermanentRedirectionMovesTheAddressThatIsRead(): void
    {
        FakeWeb::redirect(self::FEED, to: 'https://new.fake.test/feed.xml');
        FakeWeb::feed('https://new.fake.test/feed.xml', title: 'Moved', items: [['guid' => 'a', 'title' => 'A']]);

        $this->refresh();

        static::assertSame('https://new.fake.test/feed.xml', $this->feed()['url']);
        static::assertCount(1, $this->articles());
    }
}
