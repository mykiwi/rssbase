<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\AtProto\BoundedHttpClient;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\FeedLocator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * A search holds a worker of FrankenPHP: its requests share one time limit, whatever the site does.
 */
final class FeedLocatorDeadlineTest extends TestCase
{
    private MockClock $clock;

    /** @var list<mixed> the "max_duration" of each request, in the order they are sent */
    private array $durations = [];

    protected function setUp(): void
    {
        $this->clock = new MockClock();
        $this->durations = [];
    }

    public function testRedirectionsStopWhenTheTimeOfTheSearchIsSpent(): void
    {
        // Each address moves the feed again, after 4 seconds.
        $locator = $this->locator(static fn(string $url): array => [
            4,
            new MockResponse('', [
                'http_code' => 302,
                'response_headers' => ['location' => "{$url}/next"],
            ]),
        ]);

        try {
            $locator->locate('https://slow.fake.test/feed');
            static::fail('A search went on without end.');
        } catch (FeedUnreachable) {
            static::assertSame([10.0, 10.0, 7.0, 3.0], $this->durations);
        }
    }

    public function testTheFeedThatAPageAnnouncesGetsTheTimeLeft(): void
    {
        $locator = $this->locator(static fn(string $url): array => (
            str_ends_with($url, '/feed.xml')
                ? [0, new MockResponse('<rss version="2.0"><channel><title>Slow blog</title></channel></rss>')]
                : [
                    12,
                    new MockResponse(
                        '<html><head><link rel="alternate" type="application/rss+xml" href="/feed.xml"></head></html>',
                    ),
                ]
        ));

        $located = $locator->locate('https://slow.fake.test/');

        static::assertSame('Slow blog', $located->feed?->title);
        static::assertSame([10.0, 3.0], $this->durations);
    }

    /**
     * @param \Closure(string): array{int, MockResponse} $site the seconds the site takes to answer an address, and
     *                                                         its answer
     */
    private function locator(\Closure $site): FeedLocator
    {
        $transport = new MockHttpClient(function (string $method, string $url, array $options) use (
            $site,
        ): MockResponse {
            $this->durations[] = $options['max_duration'] ?? null;
            [$seconds, $answer] = $site($url);
            $this->clock->sleep($seconds);

            return $answer;
        });

        return new FeedLocator(new BoundedHttpClient($transport), $this->clock);
    }
}
