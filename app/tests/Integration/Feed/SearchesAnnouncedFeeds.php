<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountRepository;
use App\Subscription\Categories;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use Psr\Cache\CacheItemPoolInterface;

/**
 * The feed of RefreshesTheFeed, which Alice puts in the category "aggregator", and the feeds that the worker finds for
 * its articles, with an empty cache of the sites.
 *
 * @require-extends \Symfony\Bundle\FrameworkBundle\Test\KernelTestCase
 */
trait SearchesAnnouncedFeeds
{
    use RefreshesTheFeed {
        setUp as private refreshesTheFeed;
    }

    #[\Override]
    protected function setUp(): void
    {
        $this->refreshesTheFeed();
        $cache = self::getContainer()->get('cache.site_icons');
        \PHPUnit\Framework\Assert::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->clear();
    }

    /**
     * Alice puts the feed in the category "aggregator", then the worker reads it.
     *
     * @param list<array<string, string>> $entries
     */
    private function readInTheCategory(array $entries): void
    {
        $alice = Did::fromString(FakeAtProtoNetwork::ALICE_DID);
        self::service(AccountRepository::class)->recordLogin($alice, Handle::fromString(FakeAtProtoNetwork::ALICE));
        $address = self::address();
        self::service(AccountFeedRepository::class)
            ->follow(
                $alice,
                [
                    new Subscription(
                        $address,
                        'Links',
                        null,
                        $this->clock->now(),
                        Copies::one(Place::Repository, $address->recordKey()),
                        categories: Categories::of(['Aggregator']),
                    ),
                ],
                [Place::Repository],
                $this->clock->now(),
            );
        FakeWeb::feed(self::FEED, title: 'Links', items: $entries);
        $this->refresh();
    }

    /**
     * @return array<string, ?list<array{url: string, title: string}>> the feeds found for each article, by its title
     */
    private function announced(): array
    {
        $announced = [];
        foreach ($this->articles() as $article) {
            /** @var ?list<array{url: string, title: string}> $feeds */
            $feeds = null === $article['announced_feeds']
                ? null
                : json_decode((string) $article['announced_feeds'], associative: true, flags: \JSON_THROW_ON_ERROR);
            $announced[(string) $article['title']] = $feeds;
        }

        ksort($announced);

        return $announced;
    }

    /**
     * @return array<string, string>
     */
    private static function entry(string $title, string $link, string $date = 'Wed, 25 Nov 2026 11:00:00 +0000'): array
    {
        return ['guid' => $title, 'title' => $title, 'link' => $link, 'pubDate' => $date];
    }
}
