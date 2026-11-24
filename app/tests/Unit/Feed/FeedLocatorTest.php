<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\AtProto\BoundedHttpClient;
use App\Feed\Exception\NoFeedFound;
use App\Feed\FeedAddress;
use App\Feed\FeedLocator;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class FeedLocatorTest extends TestCase
{
    private FeedLocator $locator;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->locator = new FeedLocator(new BoundedHttpClient(new MockHttpClient(new FakeAtProtoNetwork())));
    }

    public function testTheAddressOfAFeedLeadsToIt(): void
    {
        FakeWeb::rssFeed('https://blog.fake.test/feed.xml', title: 'The Blog');

        $feed = $this->locator->locate('https://blog.fake.test/feed.xml')->feed;
        static::assertNotNull($feed);

        static::assertSame('The Blog', $feed->title);
        static::assertSame('https://blog.fake.test/', $feed->siteUrl);
    }

    #[TestWith(['blog.fake.test/feed.xml'])]
    #[TestWith(["  https://blog.fake.test/feed.xml \n"])]
    #[TestWith(["\u{00A0}https://blog.fake.test/feed.xml\u{200B}\u{FEFF}"])]
    public function testTheTypedAddressMayLackItsSchemeAndHaveSpaces(string $typed): void
    {
        FakeWeb::rssFeed('https://blog.fake.test/feed.xml', title: 'The Blog');

        static::assertSame('https://blog.fake.test/feed.xml', $this->locator->locate($typed)->feed?->address->value);
    }

    public function testThePageOfASiteWithOneFeedLeadsToThatFeed(): void
    {
        FakeWeb::page('https://blog.fake.test/', feeds: ['Posts' => '/feed.atom']);
        FakeWeb::atomFeed('https://blog.fake.test/feed.atom', title: 'Atom posts', site: 'https://blog.fake.test/');

        $feed = $this->locator->locate('https://blog.fake.test/')->feed;
        static::assertNotNull($feed);

        static::assertSame('https://blog.fake.test/feed.atom', $feed->address->value);
        static::assertSame('Atom posts', $feed->title);
    }

    public function testThePageOfASiteWithSeveralFeedsListsThem(): void
    {
        FakeWeb::page('https://blog.fake.test/', feeds: [
            'Posts' => 'https://blog.fake.test/posts.xml',
            'Comments' => 'comments.xml',
            'Posts again' => 'https://blog.fake.test/posts.xml',
        ]);

        $located = $this->locator->locate('https://blog.fake.test/');

        static::assertNull($located->feed);
        static::assertSame(
            ['Posts' => 'https://blog.fake.test/posts.xml', 'Comments' => 'https://blog.fake.test/comments.xml'],
            array_column(
                array_map(static fn($candidate): array => [
                    $candidate->title,
                    $candidate->address->value,
                ], $located->candidates),
                column_key: 1,
                index_key: 0,
            ),
        );
    }

    public function testAnEmptyAnswerHasNoFeed(): void
    {
        FakeAtProtoNetwork::publish('https://blog.fake.test/', body: '', contentType: 'text/html');

        $this->expectException(NoFeedFound::class);

        $this->locator->locate('https://blog.fake.test/');
    }

    public function testThePageOfASiteWithoutFeedHasNone(): void
    {
        FakeWeb::page('https://blog.fake.test/');

        $this->expectException(NoFeedFound::class);

        $this->locator->locate('https://blog.fake.test/');
    }

    public function testAFeedThatAPageAnnouncesButThatDoesNotAnswerIsNoFeed(): void
    {
        FakeWeb::page('https://blog.fake.test/', feeds: ['Posts' => 'https://gone.fake.test/feed.xml']);
        FakeAtProtoNetwork::makeUnreachable('gone.fake.test');

        $this->expectException(NoFeedFound::class);

        $this->locator->locate('https://blog.fake.test/');
    }

    public function testAChosenAddressMustBeAFeed(): void
    {
        FakeWeb::page('https://blog.fake.test/');

        $this->expectException(NoFeedFound::class);

        $this->locator->open(FeedAddress::tryFrom('https://blog.fake.test/') ?? throw new \LogicException());
    }
}
