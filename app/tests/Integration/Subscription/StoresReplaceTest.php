<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\Feed\FeedAddress;
use App\Subscription\Categories;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Store\Stores;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Integration\ResetsTheReading;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Writing a subscription again under its key, in each place where it may live.
 */
final class StoresReplaceTest extends KernelTestCase
{
    use ResetsTheReading;
    use SignsInAlice;

    private const string FEED = 'https://letters.fake.test/feed.xml';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetTheReading();
        self::signInAlice();
    }

    #[TestWith([Place::Repository])]
    #[TestWith([Place::Space])]
    #[TestWith([Place::Local])]
    public function testASubscriptionIsWrittenAgainWithItsTitleAndItsCategories(Place $place): void
    {
        $store = self::service(Stores::class)->of($place);
        $store->add([self::subscription($place, customTitle: null, categories: [])]);

        $store->replace([self::subscription($place, customTitle: 'My letters', categories: ['Paid', 'news'])]);

        $read = $store->of(self::alice());
        static::assertCount(1, $read);
        static::assertSame('My letters', $read[0]->customTitle);
        static::assertSame(['news', 'Paid'], $read[0]->categories->names());
        static::assertSame('Letters', $read[0]->title);
    }

    #[TestWith([Place::Repository])]
    #[TestWith([Place::Space])]
    public function testAKeyThatThePlaceDoesNotHoldFailsTheBatch(Place $place): void
    {
        $store = self::service(Stores::class)->of($place);
        $store->add([self::subscription($place, customTitle: null, categories: [])]);
        $other = new Subscription(
            FeedAddress::tryFrom('https://other.fake.test/feed.xml') ?? throw new \LogicException(),
            'Other',
            null,
            new \DateTimeImmutable('2026-11-20T10:00:00Z'),
            Copies::one($place, key: 'unused'),
        );

        try {
            $store->replace([self::subscription($place, customTitle: 'My letters', categories: []), $other]);
            static::fail('The place wrote a subscription that it does not hold.');
        } catch (ProviderUnreachable) {
            $records = Place::Repository === $place
                ? FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)
                : FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);
            static::assertCount(1, $records);
            static::assertArrayNotHasKey('customTitle', array_values($records)[0]);
        }
    }

    /**
     * @param list<string> $categories
     */
    private static function subscription(Place $place, ?string $customTitle, array $categories): Subscription
    {
        $feed = FeedAddress::tryFrom(self::FEED) ?? throw new \LogicException();

        return new Subscription(
            $feed,
            'Letters',
            null,
            new \DateTimeImmutable('2026-11-20T10:00:00Z'),
            Copies::one($place, $feed->recordKey()),
            $customTitle,
            Categories::of($categories),
        );
    }
}
