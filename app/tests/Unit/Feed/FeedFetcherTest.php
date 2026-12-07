<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\AtProto\BoundedHttpClient;
use App\AtProto\Deadline;
use App\Feed\Exception\FeedNotFound;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\FailureCause;
use App\Feed\FeedAddress;
use App\Feed\FeedFetcher;
use App\Feed\Validators;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FeedFetcherTest extends TestCase
{
    private FeedFetcher $fetcher;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->fetcher = new FeedFetcher(new BoundedHttpClient(new MockHttpClient(new FakeAtProtoNetwork())));
    }

    public function testADocumentComesWithItsValidators(): void
    {
        FakeAtProtoNetwork::publish(
            'https://blog.fake.test/feed.xml',
            body: '<rss/>',
            contentType: 'application/rss+xml',
            headers: [
                'etag' => '"v1"',
                'last-modified' => 'Tue, 24 Nov 2026 10:00:00 GMT',
            ],
        );

        $document = $this->fetcher->fetch(self::address('https://blog.fake.test/feed.xml'), self::deadline());

        static::assertTrue($document->modified);
        static::assertSame('<rss/>', $document->content);
        static::assertSame('"v1"', $document->validators->etag);
        static::assertSame('Tue, 24 Nov 2026 10:00:00 GMT', $document->validators->lastModified);
    }

    public function testAConditionalRequestAnswered304IsNotModified(): void
    {
        /** @var list<string> $sent */
        $sent = [];
        $fetcher = new FeedFetcher(new MockHttpClient(static function (
            string $method,
            string $url,
            array $options,
        ) use (&$sent): MockResponse {
            /** @var list<string> $headers */
            $headers = $options['headers'];
            $sent = $headers;

            return new MockResponse('', ['http_code' => 304]);
        }));

        $document = $fetcher->fetch(
            self::address('https://blog.fake.test/feed.xml'),
            self::deadline(),
            new Validators('"v1"', 'Tue, 24 Nov 2026 10:00:00 GMT'),
        );

        static::assertFalse($document->modified);
        static::assertSame('"v1"', $document->validators->etag);
        static::assertContains('If-None-Match: "v1"', $sent);
        static::assertContains('If-Modified-Since: Tue, 24 Nov 2026 10:00:00 GMT', $sent);
    }

    #[TestWith([404])]
    #[TestWith([410])]
    public function testAnAddressThatNamesNothingIsNotFound(int $status): void
    {
        FakeAtProtoNetwork::publish(
            'https://blog.fake.test/feed.xml',
            body: '',
            status: $status,
            contentType: 'text/html',
        );

        try {
            $this->fetcher->fetch(self::address('https://blog.fake.test/feed.xml'), self::deadline());
            static::fail('The missing feed was not reported.');
        } catch (FeedNotFound $exception) {
            static::assertSame($status, $exception->status);
        }
    }

    #[TestWith([500])]
    #[TestWith([403])]
    #[TestWith([304])]
    public function testAnotherRefusalIsUnreachable(int $status): void
    {
        FakeAtProtoNetwork::publish(
            'https://blog.fake.test/feed.xml',
            body: '',
            status: $status,
            contentType: 'text/html',
        );

        try {
            $this->fetcher->fetch(self::address('https://blog.fake.test/feed.xml'), self::deadline());
            static::fail('The refusal was not reported.');
        } catch (FeedUnreachable $exception) {
            static::assertSame($status, $exception->cause);
        }
    }

    public function testAPermanentRedirectionMovesTheAddressToKeep(): void
    {
        FakeWeb::redirect('https://old.fake.test/rss', to: 'https://new.fake.test/rss', status: 308);
        FakeWeb::rssFeed('https://new.fake.test/rss', title: 'Moved');

        $document = $this->fetcher->fetch(self::address('https://old.fake.test/rss'), self::deadline());

        static::assertSame('https://new.fake.test/rss', $document->kept->value);
        static::assertSame('https://new.fake.test/rss', $document->location->value);
    }

    public function testATemporaryRedirectionKeepsTheAddress(): void
    {
        FakeWeb::redirect('https://blog.fake.test/rss', to: 'https://cdn.fake.test/rss', status: 302);
        FakeWeb::rssFeed('https://cdn.fake.test/rss', title: 'Elsewhere');

        $document = $this->fetcher->fetch(self::address('https://blog.fake.test/rss'), self::deadline());

        static::assertSame('https://blog.fake.test/rss', $document->kept->value);
        static::assertSame('https://cdn.fake.test/rss', $document->location->value);
    }

    public function testAFetchPastItsDeadlineIsUnreachable(): void
    {
        $clock = new MockClock();
        $deadline = Deadline::in(15.0, $clock);
        $clock->sleep(16);

        try {
            $this->fetcher->fetch(self::address('https://blog.fake.test/feed.xml'), $deadline);
            static::fail('The deadline was not reported.');
        } catch (FeedUnreachable $exception) {
            static::assertSame(FailureCause::Timeout, $exception->cause);
        }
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
