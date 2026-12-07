<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Feed\FeedAddress;
use App\Repository\AccountFeedCategoryRepository;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountRepository;
use App\Subscription\Categories;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The index of the feeds of an account keeps the title that the account chose and the categories of each feed.
 */
final class AccountFeedCategoryTest extends KernelTestCase
{
    use GetsServices;
    use ResetsTheReading;

    private Did $alice;

    protected function setUp(): void
    {
        self::resetTheReading();
        $this->alice = Did::fromString(FakeAtProtoNetwork::ALICE_DID);
        self::service(AccountRepository::class)
            ->recordLogin($this->alice, Handle::fromString(FakeAtProtoNetwork::ALICE));
    }

    public function testTheIndexFollowsTheChosenTitleAndTheCategoriesOfEachSubscription(): void
    {
        $this->follow([
            self::subscription('a', ['Sport', 'News'], 'My A'),
            self::subscription('b', ['sport'], null, Place::Space),
        ]);

        static::assertSame(['a' => ['News', 'Sport'], 'b' => ['sport']], $this->namesByAddress());
        static::assertSame(
            ['My A', 'Feed b'],
            self::service(Connection::class)
                ->fetchFirstColumn('SELECT title FROM account_feed ORDER BY account_feed_id'),
        );

        $this->follow([
            self::subscription('a', ['Tech'], 'My A'),
            self::subscription('b', ['sport'], null, Place::Space),
        ]);

        static::assertSame(['a' => ['Tech'], 'b' => ['sport']], $this->namesByAddress());
    }

    public function testTheCategoriesOfAFeedLeaveTheIndexWithIt(): void
    {
        $this->follow([self::subscription('a', ['Sport'], null), self::subscription('b', ['News'], null)]);

        $this->follow([self::subscription('b', ['News'], null)]);

        static::assertSame(['b' => ['News']], $this->namesByAddress());
    }

    public function testALoginThatRefusesTheLibraryRemovesTheCategoriesOfItsFeeds(): void
    {
        $this->follow([
            self::subscription('a', ['Sport'], null),
            self::subscription('b', ['News'], null, Place::Space),
        ], [Place::Repository, Place::Space]);

        self::service(AccountFeedRepository::class)->forgetLibrary($this->alice);

        static::assertSame(['a' => ['Sport']], $this->namesByAddress());
    }

    /**
     * @param list<Subscription>    $subscriptions
     * @param non-empty-list<Place> $read
     */
    private function follow(array $subscriptions, array $read = [Place::Repository, Place::Space]): void
    {
        self::service(AccountFeedRepository::class)
            ->follow($this->alice, $subscriptions, $read, new \DateTimeImmutable());
    }

    /**
     * @return array<string, list<string>> by the last part of the address of each feed
     */
    private function namesByAddress(): array
    {
        $byKey = self::service(AccountFeedCategoryRepository::class)->namesOf($this->alice);
        $names = [];
        foreach (['a', 'b'] as $name) {
            $list = $byKey[self::address($name)->recordKey()] ?? null;
            if (null !== $list) {
                $names[$name] = $list;
            }
        }

        ksort($names);

        return $names;
    }

    private static function address(string $name): FeedAddress
    {
        return FeedAddress::tryFrom("https://feeds.fake.test/{$name}.xml") ?? throw new \LogicException();
    }

    /**
     * @param list<string> $categories
     */
    private static function subscription(
        string $name,
        array $categories,
        ?string $customTitle,
        Place $place = Place::Repository,
    ): Subscription {
        $feed = self::address($name);

        return new Subscription(
            $feed,
            "Feed {$name}",
            null,
            new \DateTimeImmutable('2026-11-01'),
            Copies::one($place, $feed->recordKey()),
            $customTitle,
            Categories::of($categories),
        );
    }
}
