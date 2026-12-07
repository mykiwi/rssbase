<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\Feed\FeedAddress;
use App\Subscription\Categories;
use App\Subscription\Copies;
use App\Subscription\Edit;
use App\Subscription\Place;
use App\Subscription\Store\Stores;
use App\Subscription\Subscription;
use App\Subscription\SubscriptionEdit;
use App\Subscription\Subscriptions;
use App\Subscription\Visibility;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Integration\ResetsTheReading;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The changes of the screen "Edit", written in the place of the subscription, or in another one with its visibility.
 */
final class SubscriptionEditTest extends KernelTestCase
{
    use ResetsTheReading;
    use SignsInAlice;

    private const string FEED = 'https://letters.fake.test/feed.xml';

    private const array VALUE = [
        'feedUrl' => self::FEED,
        'title' => 'Letters',
        'createdAt' => '2026-11-20T10:00:00.000Z',
        'source' => 'opml',
    ];

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetTheReading();
        self::signInAlice();
    }

    #[TestWith([Place::Repository, Visibility::Public])]
    #[TestWith([Place::Space, Visibility::Private])]
    #[TestWith([Place::Local, Visibility::Private])]
    public function testAChangeThatKeepsThePlaceUpdatesTheSubscriptionWhereItLives(
        Place $place,
        Visibility $visibility,
    ): void {
        self::put($place, self::key());

        $now = self::service(SubscriptionEdit::class)
            ->apply(self::subscription(), new Edit('My letters', Categories::of(['Paid']), $visibility));

        static::assertSame($place, $now);
        $read = self::subscription();
        static::assertSame([$place], [$read->copies->place()]);
        static::assertSame(['My letters', ['Paid']], [$read->customTitle, $read->categories->names()]);
        if (Place::Local !== $place) {
            static::assertSame('opml', self::records($place)[self::key()]['source'] ?? null);
        }
    }

    public function testAChangeOfVisibilityWritesTheChangedCopyThenDeletesTheOldOne(): void
    {
        self::put(Place::Repository, self::key());

        $now = self::service(SubscriptionEdit::class)
            ->apply(self::subscription(), new Edit(null, Categories::of(['Paid']), Visibility::Private));

        static::assertSame(Place::Space, $now);
        static::assertSame([], self::records(Place::Repository));
        static::assertSame(['Paid'], self::records(Place::Space)[self::key()]['tags'] ?? null);
        static::assertSame('opml', self::records(Place::Space)[self::key()]['source'] ?? null);
    }

    /**
     * Another client may have written a second record of the feed, next to the one of RssBase ("ours").
     *
     * @param list<string> $keys
     */
    #[TestWith([['3l4aotherclient']])]
    #[TestWith([['3l4aotherclient', 'ours']])]
    public function testARecordThatAnotherClientWroteUnderAnotherKeyMovesToTheKeyOfRssBase(array $keys): void
    {
        foreach ($keys as $key) {
            self::put(Place::Repository, 'ours' === $key ? self::key() : $key);
        }

        self::service(SubscriptionEdit::class)
            ->apply(self::subscription(), new Edit('My letters', Categories::none(), Visibility::Public));

        static::assertSame([self::key()], array_keys(self::records(Place::Repository)));
        static::assertSame('My letters', self::records(Place::Repository)[self::key()]['customTitle'] ?? null);
    }

    public function testNoChangeWritesNothing(): void
    {
        self::put(Place::Repository, self::key());
        FakeRepository::failWrite(1);

        self::service(SubscriptionEdit::class)
            ->apply(self::subscription(), new Edit(null, Categories::none(), Visibility::Public));

        static::assertArrayNotHasKey('customTitle', self::records(Place::Repository)[self::key()] ?? []);
    }

    private static function key(): string
    {
        return (FeedAddress::tryFrom(self::FEED) ?? throw new \LogicException())->recordKey();
    }

    private static function put(Place $place, string $key): void
    {
        match ($place) {
            Place::Repository => FakeRepository::put(
                FakeAtProtoNetwork::ALICE_DID,
                Subscription::COLLECTION,
                $key,
                self::VALUE,
            ),
            Place::Space => FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $key, self::VALUE),
            Place::Local => self::service(Stores::class)->of(Place::Local)->add([new Subscription(
                FeedAddress::tryFrom(self::FEED) ?? throw new \LogicException(),
                'Letters',
                null,
                new \DateTimeImmutable('2026-11-20T10:00:00Z'),
                Copies::one(Place::Local, $key),
            )]),
        };
    }

    /**
     * @return array<string, array<array-key, mixed>>
     */
    private static function records(Place $place): array
    {
        return Place::Space === $place
            ? FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)
            : FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);
    }

    private static function subscription(): Subscription
    {
        return (
            self::service(Subscriptions::class)->of(self::alice())->subscriptions[0] ?? throw new \LogicException(
                'Alice follows no feed.',
            )
        );
    }
}
