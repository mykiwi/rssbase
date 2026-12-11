<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\Article\ArticleTarget;
use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Feed\Icon\SiteIcons;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountRepository;
use App\Subscription\Categories;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ArticleTargetsTest extends KernelTestCase
{
    use RefreshesTheFeed;

    public function testAReadingKeepsTheArticleThatEachEntryRelaysAndFollowsItsChanges(): void
    {
        FakeWeb::feed(self::FEED, title: 'Links', items: [
            [
                'guid' => 'relay',
                'title' => 'Relay',
                'link' => 'https://blog.fake.test/relay',
                'description' => '<a href="/tags/web">web</a> <a href="https://elsewhere.fake.test/story">story</a>',
            ],
            [
                'guid' => 'elsewhere',
                'title' => 'Elsewhere',
                'link' => 'https://news.fake.test/a',
                'description' => '<a href="https://elsewhere.fake.test/b">b</a>',
            ],
            ['guid' => 'own', 'title' => 'Own', 'link' => 'https://blog.fake.test/own', 'description' => '<p>Text</p>'],
        ]);
        $this->refresh();

        static::assertSame(
            ['Elsewhere' => null, 'Own' => null, 'Relay' => 'https://elsewhere.fake.test/story'],
            $this->targets(),
        );

        FakeWeb::feed(self::FEED, title: 'Links', items: [
            [
                'guid' => 'relay',
                'title' => 'Relay',
                'link' => 'https://blog.fake.test/relay',
                'description' => '<a href="https://other.fake.test/story">story</a>',
            ],
            [
                'guid' => 'own',
                'title' => 'Own',
                'link' => 'https://blog.fake.test/own',
                'description' => '<p>Text, then <a href="https://www.blog.fake.test/more">more</a></p>',
            ],
        ]);
        $this->clock->sleep(3601);
        $this->refresh();

        static::assertSame(
            ['Elsewhere' => null, 'Own' => null, 'Relay' => 'https://other.fake.test/story'],
            $this->targets(),
        );
    }

    /**
     * The articles kept before the rule, as the migration that added it leaves them, find their targets at the next
     * reading of their feed, whatever its result.
     */
    #[TestWith(['unchanged'])]
    #[TestWith(['unreachable'])]
    public function testTheNextReadingFindsTheTargetsOfTheArticlesKeptBeforeTheRule(string $result): void
    {
        FakeWeb::feed(self::FEED, title: 'Links', items: [self::relay('https://elsewhere.fake.test/story')]);
        $this->refresh();
        $this->connection->executeStatement('UPDATE article SET target_url = NULL');
        $this->connection->executeStatement('UPDATE feed SET targets_version = 0');
        // The worker clears its entity manager after each message.
        self::service(EntityManagerInterface::class)->clear();

        'unreachable' === $result
            ? FakeAtProtoNetwork::makeUnreachable('blog.fake.test')
            : FakeAtProtoNetwork::publish(self::FEED, body: '', status: 304, contentType: 'text/html');
        $this->clock->sleep(3601);
        $this->refresh();

        static::assertSame(['Relay' => 'https://elsewhere.fake.test/story'], $this->targets());
        static::assertSame(ArticleTarget::VERSION, $this->feed()['targets_version']);
    }

    public function testANewSiteOfTheFeedFindsTheTargetsOfItsArticlesAgain(): void
    {
        FakeWeb::feed(self::FEED, title: 'Links', items: [self::relay('https://news.fake.test/story')]);
        $this->refresh();
        static::assertSame(['Relay' => 'https://news.fake.test/story'], $this->targets());

        // The entry leads to blog.fake.test, now another site than the one of the feed: it keeps its address.
        FakeWeb::feed(
            self::FEED,
            title: 'Links',
            items: [self::relay('https://news.fake.test/story')],
            site: 'https://news.fake.test/',
        );
        $this->clock->sleep(3601);
        $this->refresh();

        static::assertSame(['Relay' => null], $this->targets());
        static::assertSame(ArticleTarget::VERSION, $this->feed()['targets_version']);
    }

    public function testAReadingAsksForTheIconsOfTheTargetsOnlyOnceAnAccountPutsTheFeedInTheCategory(): void
    {
        $cache = self::getContainer()->get('cache.site_icons');
        static::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->clear();
        FakeWeb::feed(self::FEED, title: 'Links', items: [self::relay('https://elsewhere.fake.test/story')]);
        $this->refresh();
        static::assertFalse(self::service(SiteIcons::class)->knows('https://elsewhere.fake.test'));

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
        $this->clock->sleep(3601);
        $this->refresh();

        static::assertTrue(self::service(SiteIcons::class)->knows('https://elsewhere.fake.test'));
    }

    /**
     * @return array<string, string>
     */
    private static function relay(string $target): array
    {
        return [
            'guid' => 'relay',
            'title' => 'Relay',
            'link' => 'https://blog.fake.test/relay',
            'description' => "<a href=\"/tags/web\">web</a> <a href=\"{$target}\">story</a>",
        ];
    }

    /**
     * @return array<string, ?string> the target of each article, by title
     */
    private function targets(): array
    {
        /** @var array<string, ?string> */
        return $this->connection->fetchAllKeyValue('SELECT title, target_url FROM article ORDER BY title');
    }
}
