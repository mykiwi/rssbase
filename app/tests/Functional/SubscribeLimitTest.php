<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Each address that an account looks up costs RssBase a few requests to a site that anyone can name.
 */
final class SubscribeLimitTest extends WebTestCase
{
    use ResetsRateLimiters;
    use SubscribesThroughTheForm;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        $this->signIn();
    }

    public function testAnAccountThatLooksUpTooManyAddressesWaits(): void
    {
        FakeWeb::rssFeed('https://blog.fake.test/feed.xml', title: 'The Blog');
        self::spendTheLookupsOfAlice();

        $this->subscribe('https://blog.fake.test/feed.xml');

        self::assertResponseStatusCodeSame(429);
        self::assertInputValueSame('address', expectedValue: 'https://blog.fake.test/feed.xml');
        self::assertSelectorTextContains('[data-test="subscribe-error"]', text: 'Wait a minute');
        static::assertNotContains('GET https://blog.fake.test/feed.xml', FakeAtProtoNetwork::requests());
        static::assertSame([], self::followedFeeds());
    }

    public function testTheChoiceAmongTheFeedsOfASiteIsALookupToo(): void
    {
        FakeWeb::page('https://blog.fake.test/', feeds: ['Posts' => '/posts.xml', 'Comments' => '/comments.xml']);
        FakeWeb::rssFeed('https://blog.fake.test/comments.xml', title: 'Comments');
        $this->subscribe('https://blog.fake.test/');
        self::spendTheLookupsOfAlice();

        $this->client->submitForm('Follow this feed', ['feed' => 'https://blog.fake.test/comments.xml']);

        self::assertResponseStatusCodeSame(429);
        static::assertSame([], self::followedFeeds());
    }

    private static function spendTheLookupsOfAlice(): void
    {
        $factory = static::getContainer()->get('limiter.feed_lookups');
        static::assertInstanceOf(RateLimiterFactoryInterface::class, $factory);
        $limiter = $factory->create(FakeAtProtoNetwork::ALICE_DID);
        $limiter->consume($limiter->consume(0)->getRemainingTokens());
    }
}
