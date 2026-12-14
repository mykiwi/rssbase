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
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * A feed that stops answering, whose site announces its new feed: the line in "Subscriptions" and the page of the
 * feed propose the new address once the readings have failed for 3 days.
 */
final class FailingFeedSuggestionTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    private const string FEED = 'https://blog.fake.test/feed.xml';
    private const string NEW_FEED = 'https://blog.fake.test/new.xml';

    private ClockInterface $clock;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->clock = self::mockTime(new \DateTimeImmutable('2026-11-24 09:00:00'));
        $this->client = static::createClient();
        self::resetTheReading();
        $this->signIn();
        $this->client->followRedirects();
        self::follow(self::FEED, 'The Blog');
        FakeWeb::feed(self::FEED, title: 'The Blog', items: [[
            'guid' => 'a',
            'link' => 'https://blog.fake.test/a',
            'title' => 'A',
        ]]);
        FakeWeb::feed(self::NEW_FEED, title: 'Blog', items: [[
            'guid' => 'a',
            'link' => 'https://blog.fake.test/a',
            'title' => 'A',
        ]]);
        $this->client->request('GET', uri: '/subscriptions');
        FakeAtProtoNetwork::publish(self::FEED, body: '', status: 404, contentType: 'text/html');
        $this->readAfter(3 * 3600);
    }

    public function testTheLineAndThePageOfAFeedThatFailsForThreeDaysShowTheNewAddress(): void
    {
        FakeWeb::page('https://blog.fake.test/', ['Blog' => self::NEW_FEED]);
        $this->readAfter(2 * 86_400);
        self::assertSelectorNotExists('[data-test="feed-suggestion"]');

        $this->readAfter(86_400);

        self::assertSelectorTextSame('[data-test="suggestion-address"]', text: 'blog.fake.test/new.xml');
        self::assertSelectorTextContains('[data-test="feed-suggestion"]', text: 'New address found:');
        self::assertSelectorNotExists('[data-test="suggestion-followed"]');
        self::assertSelectorTextSame('[data-test="use-suggestion"]', text: 'Use');
        $this->client->request('GET', uri: '/feeds/' . self::key(self::FEED));
        self::assertSelectorTextSame('[data-test="suggestion-address"]', text: 'blog.fake.test/new.xml');
    }

    public function testUseFillsTheAddressOfEditAndWritesNothing(): void
    {
        FakeWeb::page('https://blog.fake.test/', ['Blog' => self::NEW_FEED]);
        $this->readAfter(3 * 86_400);
        $records = FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);

        $this->client->clickLink('Use');

        self::assertRouteSame('feeds_edit_suggestion');
        self::assertInputValueSame('address', self::NEW_FEED);
        static::assertSame($records, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testANewAddressThatTheAccountFollowsAlreadySaysSo(): void
    {
        self::follow(self::NEW_FEED, 'Blog');
        FakeWeb::page('https://blog.fake.test/', ['Blog' => self::NEW_FEED]);

        $this->readAfter(3 * 86_400);

        self::assertSelectorTextSame('[data-test="suggestion-followed"]', text: 'you already follow it');
        $this->client->request('GET', uri: '/feeds/' . self::key(self::FEED));
        self::assertSelectorTextSame('[data-test="suggestion-followed"]', text: 'you already follow it');
    }

    public function testASearchThatFoundNothingSaysSoAfterTheReason(): void
    {
        FakeWeb::page('https://blog.fake.test/');

        $this->readAfter(3 * 86_400);

        self::assertSelectorNotExists('[data-test="feed-suggestion"]');
        self::assertSelectorTextSame(
            '[data-test="feed-failure"]',
            text: 'Not responding since November 24, 2026 · not found · no other address found',
        );
        $this->client->request('GET', uri: '/feeds/' . self::key(self::FEED));
        self::assertSelectorTextSame(
            '[data-test="feed-failure"]',
            text: 'Not responding since November 24, 2026 · not found · no other address found',
        );
        $this->client->request('GET', uri: '/feeds/' . self::key(self::FEED) . '/edit/suggestion');
        self::assertInputValueSame('address', self::FEED);
    }

    public function testTheNewAddressGoesWhenTheFeedAnswersAgain(): void
    {
        FakeWeb::page('https://blog.fake.test/', ['Blog' => self::NEW_FEED]);
        $this->readAfter(3 * 86_400);
        self::assertSelectorExists('[data-test="feed-suggestion"]');

        FakeWeb::feed(self::FEED, title: 'The Blog', items: [[
            'guid' => 'a',
            'link' => 'https://blog.fake.test/a',
            'title' => 'A',
        ]]);
        $this->readAfter(3 * 3600);

        self::assertSelectorNotExists('[data-test="feed-failure"]');
        self::assertSelectorNotExists('[data-test="feed-suggestion"]');
    }

    /**
     * Opens "Subscriptions" this many seconds later: the feeds not read for 2 hours are read first.
     */
    private function readAfter(int $seconds): void
    {
        $this->clock->sleep($seconds);
        $this->client->request('GET', uri: '/subscriptions');
    }

    private static function follow(string $feed, string $title): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key($feed), [
            'feedUrl' => $feed,
            'title' => $title,
            'createdAt' => '2026-11-24T08:00:00.000Z',
        ]);
    }

    private static function key(string $feed): string
    {
        return (FeedAddress::tryFrom($feed) ?? throw new \LogicException())->recordKey();
    }
}
