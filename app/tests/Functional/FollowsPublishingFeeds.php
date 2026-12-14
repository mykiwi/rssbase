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
use Symfony\Component\DomCrawler\Crawler;

/**
 * Alice signs in, then follows feeds of https://<title>.fake.test/ that publish the entries of a test.
 *
 * @require-extends WebTestCase
 */
trait FollowsPublishingFeeds
{
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        $this->signIn();
        $this->client->followRedirects();
    }

    /**
     * Alice follows the feed of https://<title>.fake.test/, which publishes these entries, each at the address of its
     * title on the site unless $links gives another one.
     *
     * @param array<string, string>                                     $entries the date of each entry, by its title
     * @param array<string, string>                                     $links   by title
     * @param ?\Closure(string, string, string, array<string, mixed>): void $put     FakeSpaces::put(...) for a private
     *                                                                           subscription
     */
    private function follow(string $title, array $entries, array $links = [], ?\Closure $put = null): void
    {
        $site = 'https://' . strtolower($title) . '.fake.test/';
        $address = FeedAddress::tryFrom("{$site}feed.xml") ?? throw new \LogicException();
        $items = [];
        foreach ($entries as $entry => $date) {
            $items[] = [
                'guid' => $entry,
                'title' => $entry,
                'link' => $links[$entry] ?? $site . strtolower(str_replace(' ', replace: '-', subject: $entry)),
                'pubDate' => $date,
            ];
        }
        FakeWeb::feed($address->value, title: $title, items: $items, site: $site);
        ($put ?? FakeRepository::put(...))(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            $address->recordKey(),
            [
                'feedUrl' => $address->value,
                'title' => $title,
                'createdAt' => '2026-09-01T08:00:00.000Z',
            ],
        );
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
