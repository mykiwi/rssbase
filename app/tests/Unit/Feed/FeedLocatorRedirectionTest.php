<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\AtProto\BoundedHttpClient;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\FeedLocator;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FeedLocatorRedirectionTest extends TestCase
{
    private FeedLocator $locator;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->locator = new FeedLocator(new BoundedHttpClient(new MockHttpClient(new FakeAtProtoNetwork())));
    }

    public function testTheAddressKeptIsTheOneAfterTheRedirections(): void
    {
        FakeWeb::redirect('http://old.fake.test/rss', to: 'https://new.fake.test/rss');
        FakeWeb::redirect('https://new.fake.test/rss', to: '/feed.xml');
        FakeWeb::rssFeed('https://new.fake.test/feed.xml', title: 'Moved');

        static::assertSame(
            'https://new.fake.test/feed.xml',
            $this->locator->locate('http://old.fake.test/rss')->feed?->address->value,
        );
    }

    #[TestWith([302])]
    #[TestWith([303])]
    #[TestWith([307])]
    public function testATemporaryRedirectionKeepsTheAddressBeforeIt(int $status): void
    {
        FakeWeb::redirect('http://old.fake.test/rss', to: 'https://blog.fake.test/rss');
        FakeWeb::redirect('https://blog.fake.test/rss', to: 'https://cdn.fake.test/signed/rss', status: $status);
        FakeWeb::redirect('https://cdn.fake.test/signed/rss', to: 'https://cdn.fake.test/rss', status: 308);
        FakeAtProtoNetwork::publish(
            'https://cdn.fake.test/rss',
            body: '<rss version="2.0"><channel><title>A</title><link>/about</link></channel></rss>',
            contentType: 'application/rss+xml',
        );

        $feed = $this->locator->locate('http://old.fake.test/rss')->feed;
        static::assertNotNull($feed);

        static::assertSame('https://blog.fake.test/rss', $feed->address->value);
        // The links of the document still resolve against the address it came from.
        static::assertSame('https://cdn.fake.test/about', $feed->siteUrl);
    }

    public function testRedirectionsWithoutEndAreUnreachable(): void
    {
        FakeWeb::redirect('https://loop.fake.test/a', to: 'https://loop.fake.test/b');
        FakeWeb::redirect('https://loop.fake.test/b', to: 'https://loop.fake.test/a');

        $this->expectException(FeedUnreachable::class);

        $this->locator->locate('https://loop.fake.test/a');
    }

    #[TestWith(['https://nowhere.fake.test/feed.xml'])]
    #[TestWith(['not an address'])]
    #[TestWith(['ftp://blog.fake.test/feed.xml'])]
    public function testAnAddressThatDoesNotAnswerIsUnreachable(string $typed): void
    {
        $this->expectException(FeedUnreachable::class);

        $this->locator->locate($typed);
    }

    /**
     * The address answers: its answer is larger than the client reads, 256 KiB here.
     */
    public function testAFeedLargerThanTheClientReadsIsTooLarge(): void
    {
        FakeAtProtoNetwork::publish(
            'https://big.fake.test/feed.xml',
            body: '<rss version="2.0"><channel><title>Big</title>'
            . str_repeat(' ', times: 300 * 1024)
            . '</channel></rss>',
            contentType: 'application/rss+xml',
        );

        $this->expectException(FeedTooLarge::class);

        $this->locator->locate('https://big.fake.test/feed.xml');
    }

    public function testAnUnreachableHostIsUnreachable(): void
    {
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');

        $this->expectException(FeedUnreachable::class);

        $this->locator->locate('https://blog.fake.test/feed.xml');
    }

    /**
     * The guard of production, which the other tests leave out: it refuses an address of a private network before
     * any request.
     */
    #[TestWith(['http://127.0.0.1/feed.xml'])]
    #[TestWith(['http://192.168.1.1:8080/feed.xml'])]
    #[TestWith(['http://[::1]/feed.xml'])]
    public function testAnAddressOfAPrivateNetworkIsUnreachable(string $typed): void
    {
        $requests = 0;
        $transport = new MockHttpClient(static function () use (&$requests): MockResponse {
            ++$requests;

            return new MockResponse('<rss><channel><title>Inside</title></channel></rss>');
        });
        $locator = new FeedLocator(new BoundedHttpClient(new NoPrivateNetworkHttpClient($transport)));

        try {
            $locator->locate($typed);
            static::fail('An address of a private network was read.');
        } catch (FeedUnreachable) {
            static::assertSame(0, $requests);
        }
    }
}
