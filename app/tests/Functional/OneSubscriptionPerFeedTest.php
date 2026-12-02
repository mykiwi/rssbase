<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Rules 6 and 7 of story 007: a feed is followed once, whatever its visibility and whoever wrote its copies.
 */
final class OneSubscriptionPerFeedTest extends WebTestCase
{
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    private const string FEED = 'https://letters.fake.test/feed.xml?token=s3cr3t';

    private const array VALUE = [
        'feedUrl' => self::FEED,
        'title' => 'Letters',
        'createdAt' => '2026-11-20T10:00:00.000Z',
    ];

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        FakeWeb::rssFeed(self::FEED, title: 'Letters', site: 'https://letters.fake.test/');
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), self::VALUE);
    }

    public function testAFeedFollowedInPrivateIsAlreadyFollowedInPublic(): void
    {
        $this->signIn();

        $this->subscribe(self::FEED);

        self::assertSelectorTextSame('[data-test="subscribe-error"]', text: 'You already follow this feed.');
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testAPublicCopyThatAnotherAppWroteUnderAnotherKeyLeavesAtTheVisit(): void
    {
        FakeRepository::put(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            key: 'written-elsewhere',
            value: self::VALUE,
        );
        $this->signIn();

        $this->client->request('GET', uri: '/subscriptions');

        self::assertSelectorCount(1, selector: '[data-test="feed"]');
        self::assertSelectorTextSame('[data-test="private-badge"]', text: 'Private');
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    private static function key(): string
    {
        return (FeedAddress::tryFrom(self::FEED) ?? throw new \LogicException())->recordKey();
    }
}
