<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\Feed\FeedAddress;
use App\Subscription\Categories;
use App\Subscription\CategoryChange;
use App\Subscription\Copies;
use App\Subscription\FollowedFeeds;
use App\Subscription\Place;
use App\Subscription\Store\Stores;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Integration\ResetsTheReading;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A category renamed or deleted in every subscription that has it, wherever the subscription lives.
 */
final class CategoryChangeTest extends KernelTestCase
{
    use ResetsTheReading;
    use SignsInAlice;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetTheReading();
        self::signInAlice();
    }

    public function testARenamedCategoryChangesInEveryPlaceAndMergesWithAnExistingOne(): void
    {
        self::put(Place::Repository, 'a', ['Sprot', 'News']);
        self::put(Place::Space, 'b', ['sprot', 'Sport']);
        self::put(Place::Local, 'c', ['SPROT']);
        self::put(Place::Repository, 'd', ['News']);
        self::index();

        static::assertSame(0, self::service(CategoryChange::class)->rename('Sprot', 'Sport'));

        static::assertSame(
            ['a' => ['News', 'Sport'], 'b' => ['Sport'], 'c' => ['Sport'], 'd' => ['News']],
            self::categories(),
        );
    }

    public function testADeletedCategoryLeavesEveryFeedFollowed(): void
    {
        self::put(Place::Repository, 'a', ['Sport', 'News']);
        self::put(Place::Space, 'b', ['sport']);
        self::index();

        static::assertSame(0, self::service(CategoryChange::class)->delete('SPORT'));

        static::assertSame(['a' => ['News'], 'b' => []], self::categories());
    }

    public function testABatchThatFailsIsCountedAndDoingItAgainFinishes(): void
    {
        foreach (range(start: 1, end: 201) as $number) {
            self::put(Place::Repository, (string) $number, ['Sprot']);
        }

        self::index();
        FakeRepository::failWrite(2);

        static::assertSame(1, self::service(CategoryChange::class)->rename('Sprot', 'Sport'));
        static::assertSame(0, self::service(CategoryChange::class)->rename('Sprot', 'Sport'));
        static::assertSame([['Sport']], array_values(array_unique(self::categories(), \SORT_REGULAR)));
    }

    /**
     * @param list<string> $categories
     */
    private static function put(Place $place, string $name, array $categories): void
    {
        $feed = FeedAddress::tryFrom("https://feeds.fake.test/{$name}.xml") ?? throw new \LogicException();
        $value = ['feedUrl' => $feed->value, 'tags' => $categories, 'createdAt' => '2026-11-20T10:00:00.000Z'];

        match ($place) {
            Place::Repository => FakeRepository::put(
                FakeAtProtoNetwork::ALICE_DID,
                Subscription::COLLECTION,
                $feed->recordKey(),
                $value,
            ),
            Place::Space => FakeSpaces::put(
                FakeAtProtoNetwork::ALICE_DID,
                Subscription::COLLECTION,
                $feed->recordKey(),
                $value,
            ),
            Place::Local => self::service(Stores::class)->of(Place::Local)->add([new Subscription(
                $feed,
                null,
                null,
                new \DateTimeImmutable('2026-11-20T10:00:00Z'),
                Copies::one(Place::Local, $feed->recordKey()),
                null,
                Categories::of($categories),
            )]),
        };
    }

    /**
     * The visit that writes the categories in the index, which the change counts.
     */
    private static function index(): void
    {
        self::service(FollowedFeeds::class)->of(self::alice());
    }

    /**
     * @return array<string, list<string>> the categories of each subscription, by the name of its feed
     */
    private static function categories(): array
    {
        $categories = [];
        foreach (self::service(FollowedFeeds::class)->of(self::alice()) ?? [] as $subscription) {
            $categories[basename($subscription->feed->value, suffix: '.xml')] = $subscription->categories->names();
        }

        ksort($categories);

        return $categories;
    }
}
