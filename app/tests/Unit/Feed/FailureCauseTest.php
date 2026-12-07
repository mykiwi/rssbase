<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\AtProto\Deadline;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\FailureCause;
use App\Feed\FeedAddress;
use App\Feed\FeedFetcher;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FailureCauseTest extends TestCase
{
    /**
     * Messages of curl_error() as CurlResponse writes them, and of the client itself.
     */
    #[TestWith(['Could not resolve host: blog.fake.test for "https://blog.fake.test/feed.xml".', FailureCause::Dns])]
    #[TestWith(["Couldn't resolve host name for \"https://blog.fake.test/feed.xml\".", FailureCause::Dns])]
    #[TestWith([
        "Failed to connect to blog.fake.test port 443 after 3 ms: Couldn't connect to server for \"https://blog.fake.test/\".",
        FailureCause::Refused,
    ])]
    #[TestWith(['Connection refused.', FailureCause::Refused])]
    #[TestWith([
        'Failed to connect to blog.fake.test port 443 after 10001 ms: Connection timed out for "https://blog.fake.test/".',
        FailureCause::Timeout,
    ])]
    #[TestWith([
        'Operation timed out after 15001 milliseconds with 0 bytes received for "https://blog.fake.test/".',
        FailureCause::Timeout,
    ])]
    #[TestWith(['Idle timeout reached for "https://blog.fake.test/feed.xml".', FailureCause::Timeout])]
    #[TestWith(['Max duration was reached for "https://blog.fake.test/feed.xml".', FailureCause::Timeout])]
    #[TestWith([
        'SSL certificate problem: certificate has expired for "https://blog.fake.test/feed.xml".',
        FailureCause::Tls,
    ])]
    #[TestWith([
        "SSL: no alternative certificate subject name matches target host name 'blog.fake.test' for \"https://blog.fake.test/\".",
        FailureCause::Tls,
    ])]
    #[TestWith([
        'OpenSSL SSL_read: Connection reset by peer, errno 104 for "https://blog.fake.test/".',
        FailureCause::Reset,
    ])]
    #[TestWith(['Empty reply from server for "https://blog.fake.test/feed.xml".', FailureCause::Reset])]
    #[TestWith([
        'HTTP/2 stream 1 was not closed cleanly: PROTOCOL_ERROR (err 1) for "https://blog.fake.test/".',
        FailureCause::Reset,
    ])]
    #[TestWith(['Host "localhost" is blocked for "http://localhost/feed.xml".', FailureCause::Blocked])]
    #[TestWith(['IP "10.0.0.1" is blocked for "http://10.0.0.1/feed.xml".', FailureCause::Blocked])]
    #[TestWith(['Something new happened for "https://blog.fake.test/feed.xml".', FailureCause::Network])]
    public function testAnErrorOfTheTransportGetsItsCauseFromItsMessage(string $message, FailureCause $cause): void
    {
        static::assertSame($cause, FailureCause::ofTransport($message));
    }

    /**
     * The message names the site, whose address may hold the words of another cause.
     */
    #[TestWith([
        'Could not resolve host: blog.example for "https://blog.example/tags/timeout/feed.xml".',
        FailureCause::Dns,
    ])]
    #[TestWith(['Could not resolve host: timeout for "https://timeout/feed.xml".', FailureCause::Dns])]
    #[TestWith(['Network is unreachable for "https://hassle-free.example/feed".', FailureCause::Network])]
    #[TestWith(['Host "timeout.local" is blocked for "http://timeout.local/feed.xml".', FailureCause::Blocked])]
    #[TestWith([
        'Failed to connect to ssl.example port 443 after 3 ms: Could not connect to server for "https://ssl.example/".',
        FailureCause::Refused,
    ])]
    #[TestWith([
        'OpenSSL SSL_connect: SSL_ERROR_SYSCALL in connection to reset.example:443 for "https://reset.example/".',
        FailureCause::Tls,
    ])]
    public function testTheAddressOfTheSiteNeverGivesTheCause(string $message, FailureCause $cause): void
    {
        static::assertSame($cause, FailureCause::ofTransport($message));
    }

    public function testTheFetcherGivesTheCauseOfAnErrorOfTheTransport(): void
    {
        $fetcher = new FeedFetcher(new MockHttpClient(new MockResponse(info: [
            'error' => 'Could not resolve host: blog.fake.test',
        ])));

        static::assertSame(FailureCause::Dns, self::causeOf($fetcher, 'https://blog.fake.test/feed.xml'));
    }

    public function testTooManyRedirectionsAreACause(): void
    {
        FakeAtProtoNetwork::reset();
        for ($hop = 0; $hop <= 6; ++$hop) {
            FakeWeb::redirect("https://blog.fake.test/{$hop}", to: 'https://blog.fake.test/' . ($hop + 1), status: 302);
        }

        $fetcher = new FeedFetcher(new MockHttpClient(new FakeAtProtoNetwork()));

        static::assertSame(FailureCause::Redirects, self::causeOf($fetcher, 'https://blog.fake.test/0'));
    }

    private static function causeOf(FeedFetcher $fetcher, string $url): int|FailureCause
    {
        try {
            $fetcher->fetch(
                FeedAddress::tryFrom($url) ?? throw new \LogicException(),
                Deadline::in(15.0, new NativeClock()),
            );
        } catch (FeedUnreachable $exception) {
            return $exception->cause;
        }

        throw new \LogicException('The fetch did not fail.');
    }
}
