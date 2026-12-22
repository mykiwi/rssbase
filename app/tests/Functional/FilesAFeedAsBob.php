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
use PHPUnit\Framework\Attributes\Before;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * Bob, whom ADMIN_DIDS lists in the tests, follows a feed that publishes articles, and opens its screen "Edit".
 *
 * @require-extends WebTestCase
 */
trait FilesAFeedAsBob
{
    use InteractsWithLiveComponents;
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SignsInThroughTheFakeProvider;

    private const string FEED = 'https://letters.fake.test/feed.xml';

    private KernelBrowser $client;

    #[Before]
    protected function publishTheFeed(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        FakeWeb::feed(self::FEED, title: 'Letters', items: [['guid' => '1', 'title' => 'A match in the rain']]);
    }

    /**
     * @param list<string> $categories
     */
    private static function follow(string $address, array $categories, string $did = FakeAtProtoNetwork::BOB_DID): void
    {
        FakeRepository::put($did, Subscription::COLLECTION, self::key($address), [
            'feedUrl' => $address,
            'title' => 'A feed',
            'tags' => $categories,
            'createdAt' => '2026-11-20T10:00:00.000Z',
        ]);
    }

    private function signIn(string $handle = FakeAtProtoNetwork::BOB, string $did = FakeAtProtoNetwork::BOB_DID): void
    {
        self::answer($this->client, self::submitHandle($this->client, $handle), $did);
    }

    private function component(): TestLiveComponent
    {
        return $this->createLiveComponent('SuggestedCategories', ['feedKey' => self::key(self::FEED)], $this->client);
    }

    private static function key(string $address): string
    {
        return (FeedAddress::tryFrom($address) ?? throw new \LogicException())->recordKey();
    }
}
