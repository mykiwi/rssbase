<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\AtProto\BoundedHttpClient;
use App\Entity\Feed;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\FailureCause;
use App\Feed\FeedFailure;
use App\Feed\FeedFetcher;
use App\Feed\FeedLocator;
use App\Feed\ReadingFailure;
use App\Feed\Refresh\FeedReader;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * The kind and the cause of a failed reading, as the feed keeps them.
 */
final class FeedReaderTest extends TestCase
{
    private const string FEED = 'https://blog.fake.test/feed.xml';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
    }

    public function testAFeedWithoutAnAddressIsUnreachableForAnInvalidAddress(): void
    {
        self::assertFailure(FeedFailure::Unreachable, FailureCause::InvalidAddress, self::read('not an address'));
    }

    public function testAnAnswerLargerThanTheReaderReadsIsUnreadableForItsSize(): void
    {
        FakeWeb::feed(self::FEED, title: 'Blog', items: [['guid' => 'a', 'title' => str_repeat('A', times: 2048)]]);

        self::assertFailure(FeedFailure::Unreadable, FailureCause::TooLarge, self::read(self::FEED, maxBytes: 1024));
    }

    public function testAFeedThatIsGoneIsNotFoundWithItsStatus(): void
    {
        FakeAtProtoNetwork::publish(self::FEED, body: '', status: 410, contentType: 'text/html');

        self::assertFailure(FeedFailure::NotFound, 410, self::read(self::FEED));
    }

    public function testATypedAddressThatAnswers404KeepsItsStatusAsTheCauseOfBeingUnreachable(): void
    {
        FakeAtProtoNetwork::publish(self::FEED, body: '', status: 404, contentType: 'text/html');
        $locator = new FeedLocator(new BoundedHttpClient(new MockHttpClient(new FakeAtProtoNetwork())));

        try {
            $locator->locate(self::FEED);
            static::fail('The missing feed was not reported.');
        } catch (FeedUnreachable $exception) {
            static::assertSame(404, $exception->cause);
        }
    }

    private static function read(string $url, int $maxBytes = 2_097_152): mixed
    {
        $reader = new FeedReader(
            new FeedFetcher(new BoundedHttpClient(new MockHttpClient(new FakeAtProtoNetwork()), $maxBytes)),
            new NativeClock(),
        );

        return $reader->readEach([new Feed('key', $url, new \DateTimeImmutable())])->current();
    }

    private static function assertFailure(FeedFailure $failure, int|FailureCause $cause, mixed $reading): void
    {
        static::assertInstanceOf(ReadingFailure::class, $reading);
        static::assertSame([$failure, $cause], [$reading->failure, $reading->cause]);
    }
}
