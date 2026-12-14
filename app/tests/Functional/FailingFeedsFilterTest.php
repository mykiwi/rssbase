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
use Symfony\Component\DomCrawler\Crawler;

/**
 * The pill "Failing (N)" of the filter of "Subscriptions", for an account without categories.
 */
final class FailingFeedsFilterTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    private const array FEEDS = [
        'https://blog.fake.test/feed.xml' => 'The Blog',
        'https://other.fake.test/feed.xml' => 'Other',
        'https://fine.fake.test/feed.xml' => 'Fine',
    ];

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        $this->signIn();
        $this->client->followRedirects();
        foreach (self::FEEDS as $feed => $title) {
            $address = FeedAddress::tryFrom($feed) ?? throw new \LogicException();
            FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $address->recordKey(), [
                'feedUrl' => $feed,
                'title' => $title,
                'createdAt' => '2026-11-24T08:00:00.000Z',
            ]);
        }
    }

    public function testFailingKeepsTheFeedsThatFailUntilTheyAnswerAgain(): void
    {
        $clock = self::mockTime(new \DateTimeImmutable('2026-11-24 09:00:00'));
        FakeWeb::feed('https://fine.fake.test/feed.xml', title: 'Fine', items: []);
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        FakeAtProtoNetwork::makeUnreachable('other.fake.test');
        $this->client->request('GET', uri: '/subscriptions');
        static::assertSame(['All', 'Failing (2)'], $this->texts('[data-test="subscriptions-filter"] a'));

        $this->client->clickLink('Failing (2)');

        self::assertSelectorTextSame('[data-test="filter-failing"][aria-current="page"]', text: 'Failing (2)');
        static::assertSame(['Other', 'The Blog'], $this->texts('[data-test="feed-title"]'));

        FakeAtProtoNetwork::reset();
        foreach (self::FEEDS as $feed => $title) {
            FakeWeb::feed($feed, title: $title, items: []);
        }
        $clock->sleep(3 * 3600);
        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorNotExists('[data-test="subscriptions-filter"]');
    }

    /**
     * @return list<string>
     */
    private function texts(string $selector): array
    {
        return $this->client
            ->getCrawler()
            ->filter($selector)
            ->each(static fn(Crawler $node): string => $node->text());
    }
}
