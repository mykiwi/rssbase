<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\AtProto\BoundedHttpClient;
use App\AtProto\Deadline;
use App\Feed\Exception\FeedNotFound;
use App\Feed\FeedAddress;
use App\Feed\FeedFetcher;
use App\Feed\FetchedDocument;
use App\Feed\Validators;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Documents fetched together, as the worker reads the feeds that a reader waits for.
 */
final class FetchEachTest extends TestCase
{
    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
    }

    public function testDocumentsFetchedTogetherWaitForTheNetworkAtOnceAndEachComesBackWithItsKey(): void
    {
        FakeWeb::rssFeed('https://a.fake.test/rss', title: 'A');
        FakeWeb::redirect('https://b.fake.test/rss', to: 'https://c.fake.test/rss', status: 308);
        FakeWeb::rssFeed('https://c.fake.test/rss', title: 'C');
        FakeAtProtoNetwork::publish('https://d.fake.test/rss', body: '', status: 410, contentType: 'text/html');
        $network = new FakeAtProtoNetwork();
        $requested = [];
        $client = new MockHttpClient(
            /** @param array<string, mixed> $options */
            static function (string $method, string $url, array $options) use ($network, &$requested): MockResponse {
                $requested[] = $url;

                return $network($method, $url, $options);
            },
        );

        $fetched = new FeedFetcher(new BoundedHttpClient($client))->fetchEach(
            [
                'a' => [self::address('https://a.fake.test/rss'), new Validators()],
                'b' => [self::address('https://b.fake.test/rss'), new Validators()],
                'd' => [self::address('https://d.fake.test/rss'), new Validators()],
            ],
            self::deadline(...),
            concurrency: 2,
        );

        $fetched->current();
        // The first two wait for the network together, the third one for a place.
        static::assertContains('https://a.fake.test/rss', $requested);
        static::assertContains('https://b.fake.test/rss', $requested);
        static::assertNotContains('https://d.fake.test/rss', $requested);

        // The address to keep of each document, or the status of the one that is gone.
        $outcomes = [];
        for (; $fetched->valid(); $fetched->next()) {
            $outcome = $fetched->current();
            $outcomes[$fetched->key()] = match (true) {
                $outcome instanceof FetchedDocument => $outcome->kept->value,
                $outcome instanceof FeedNotFound => $outcome->status,
                default => null,
            };
        }

        ksort($outcomes);
        static::assertSame(['a' => 'https://a.fake.test/rss', 'b' => 'https://c.fake.test/rss', 'd' => 410], $outcomes);
        static::assertCount(4, $requested);
    }

    public function testEachDocumentHasItsWholeTimeFromItsFirstRequest(): void
    {
        FakeWeb::rssFeed('https://a.fake.test/rss', title: 'A');
        FakeWeb::rssFeed('https://b.fake.test/rss', title: 'B');
        $clock = new MockClock();
        $network = new FakeAtProtoNetwork();
        // Each answer takes longer than the time of a document.
        $client = new MockHttpClient(
            /** @param array<string, mixed> $options */
            static function (string $method, string $url, array $options) use ($clock, $network): MockResponse {
                $clock->sleep(16);

                return $network($method, $url, $options);
            },
        );

        $fetched = new FeedFetcher($client)->fetchEach(
            [
                'a' => [self::address('https://a.fake.test/rss'), new Validators()],
                'b' => [self::address('https://b.fake.test/rss'), new Validators()],
            ],
            static fn(): Deadline => Deadline::in(15.0, $clock),
            concurrency: 1,
        );

        static::assertContainsOnlyInstancesOf(FetchedDocument::class, iterator_to_array($fetched));
    }

    private static function address(string $url): FeedAddress
    {
        return FeedAddress::tryFrom($url) ?? throw new \LogicException();
    }

    private static function deadline(): Deadline
    {
        return Deadline::in(15.0, new NativeClock());
    }
}
