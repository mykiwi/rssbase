<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class SubscriptionsTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    private const string FEED = 'https://blog.fake.test/feed.xml';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        $this->signIn();
        $this->client->followRedirects();
        $address = FeedAddress::tryFrom(self::FEED) ?? throw new \LogicException();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $address->recordKey(), [
            'feedUrl' => $address->value,
            'title' => 'The Blog',
            'createdAt' => '2026-11-24T10:00:00.000Z',
        ]);
    }

    public function testArticlesLeadsToSubscriptionsAndBack(): void
    {
        $this->client->request('GET', uri: '/feeds');
        $this->client->clickLink('Subscriptions');

        self::assertSelectorTextSame('h1', text: 'Subscriptions');
        $this->client->clickLink('Articles');
        self::assertRouteSame('feeds');
    }

    public function testAFeedThatNeverAnsweredIsMarked(): void
    {
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');

        $this->client->request('GET', uri: '/subscriptions');

        self::assertSelectorTextSame('[data-test="feed-failure"]', text: 'Not responding · unreachable');
    }

    public function testAFeedThatStoppedAnsweringIsMarkedWithItsLastReadingUntilItAnswersAgain(): void
    {
        $clock = self::mockTime(new \DateTimeImmutable('2026-11-24 09:00:00'));
        FakeWeb::feed(self::FEED, title: 'The Blog', items: [['guid' => 'a', 'title' => 'A']]);
        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorNotExists('[data-test="feed-failure"]');

        FakeAtProtoNetwork::publish(self::FEED, body: '', status: 404, contentType: 'text/html');
        $clock->sleep(3 * 3600);
        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorTextSame(
            '[data-test="feed-failure"]',
            text: 'Not responding since November 24, 2026 · not found',
        );

        FakeWeb::feed(self::FEED, title: 'The Blog', items: [['guid' => 'a', 'title' => 'A']]);
        $clock->sleep(3 * 3600);
        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorNotExists('[data-test="feed-failure"]');
    }

    public function testTheTitleOfAFeedOpensItsPage(): void
    {
        FakeWeb::feed(self::FEED, title: 'The Blog', items: [['guid' => 'a', 'title' => 'A post']]);
        $this->client->request('GET', uri: '/subscriptions');

        $this->client->clickLink('The Blog');

        self::assertRouteSame('feeds_show');
        self::assertSelectorTextSame('[data-test="article-title"]', text: 'A post');
    }
}
