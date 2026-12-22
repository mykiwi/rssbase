<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Feed\FeedAddress;
use App\Feed\Refresh\RefreshDueFeeds;
use App\Feed\Refresh\RefreshDueFeedsHandler;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountFeedRows;
use App\Repository\AccountFeedSuggestions;
use App\Repository\AccountRepository;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The categories suggested to an account for a feed live on the row of the feed in its index.
 */
final class AccountFeedSuggestionsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use GetsServices;
    use ResetsTheReading;

    private const string FEED = 'https://letters.fake.test/feed.xml';
    private const string MOVED = 'https://moved.fake.test/feed.xml';

    private Did $alice;
    private Did $bob;
    private string $key;
    private ClockInterface $clock;
    private AccountFeedSuggestions $suggestions;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->clock = self::mockTime(new \DateTimeImmutable('2026-12-22 09:00:00'));
        self::resetTheReading();
        $this->alice = Did::fromString(FakeAtProtoNetwork::ALICE_DID);
        $this->bob = Did::fromString(FakeAtProtoNetwork::BOB_DID);
        foreach ([
            FakeAtProtoNetwork::ALICE => $this->alice,
            FakeAtProtoNetwork::BOB => $this->bob,
        ] as $handle => $did) {
            self::service(AccountRepository::class)->recordLogin($did, Handle::fromString($handle));
            self::service(AccountRepository::class)->recordVisit($did, $this->clock->now());
            $this->visit($did, [self::subscription(self::FEED)]);
        }
        $this->key = self::subscription(self::FEED)->key();
        $this->suggestions = self::service(AccountFeedSuggestions::class);
    }

    public function testASearchIsTakenOnceUntilItFailsOrItsResultIsTooOld(): void
    {
        $secondsLeft = fn(): ?int => $this->suggestions
            ->state($this->alice, $this->key)
            ?->secondsLeft($this->clock->now());

        static::assertTrue($this->take());
        static::assertFalse($this->take());
        static::assertSame(28, $secondsLeft());

        $this->clock->sleep(27);
        static::assertFalse($this->take());
        static::assertSame(1, $secondsLeft());
        $this->clock->sleep(1);
        static::assertSame(0, $secondsLeft());
        static::assertTrue($this->take());

        $this->suggestions->abandonSearch($this->alice, $this->key, $this->clock->now());
        static::assertSame(0, $secondsLeft());
        static::assertTrue($this->take());

        $this->save(['Sport', 'École']);
        static::assertSame(['Sport', 'École'], $this->names($this->alice));
        static::assertSame(0, $secondsLeft());
        static::assertFalse($this->take());
        static::assertNull($this->names($this->bob));

        $this->clock->sleep(30 * 86_400);
        static::assertNull($this->names($this->alice));
        static::assertTrue($this->take());
    }

    public function testAVisitAndAChangeOfVisibilityKeepTheSuggestions(): void
    {
        $this->save([]);

        $this->visit($this->alice, [self::subscription(self::FEED, title: 'My letters', place: Place::Local)]);

        static::assertSame([], $this->names($this->alice));
    }

    public function testTheSuggestionsGoWithTheSubscription(): void
    {
        $this->save(['Sport']);
        $this->visit($this->alice, []);
        // The answer of the model came after the account left the feed.
        $this->save(['Sport']);
        $this->visit($this->alice, [self::subscription(self::FEED)]);
        static::assertNull($this->names($this->alice));

        $this->save(['Sport']);
        self::service(AccountFeedRows::class)
            ->moved($this->alice, self::subscription(self::FEED), self::subscription(self::MOVED), $this->clock->now());
        static::assertNull($this->suggestions->state($this->alice, $this->key));
        static::assertNull(
            $this->suggestions
                ->state($this->alice, self::subscription(self::MOVED)->key())
                ?->names($this->clock->now()),
        );
    }

    public function testABeatErasesTheSuggestionsAfter30Days(): void
    {
        $this->save(['Sport']);
        $savedAt = $this->clock->now();

        // As of the day they came: erased, not only too old.
        foreach ([[(30 * 86_400) - 1, ['Sport']], [1, null]] as [$seconds, $expected]) {
            $this->clock->sleep($seconds);
            self::service(AccountRepository::class)->recordVisit($this->alice, $this->clock->now());
            self::service(RefreshDueFeedsHandler::class)(new RefreshDueFeeds());
            static::assertSame($expected, $this->suggestions->state($this->alice, $this->key)?->names($savedAt));
        }
    }

    private function take(): bool
    {
        return $this->suggestions->takeSearch($this->alice, $this->key, $this->clock->now());
    }

    /**
     * @param list<string> $names
     */
    private function save(array $names): void
    {
        $this->suggestions->save($this->alice, $this->key, $names, $this->clock->now());
    }

    /**
     * @return ?list<string>
     */
    private function names(Did $did): ?array
    {
        $state = $this->suggestions->state($did, $this->key);
        static::assertNotNull($state);

        return $state->names($this->clock->now());
    }

    /**
     * @param list<Subscription> $subscriptions
     */
    private function visit(Did $did, array $subscriptions): void
    {
        self::service(AccountFeedRepository::class)->follow($did, $subscriptions, Place::cases(), $this->clock->now());
    }

    private static function subscription(
        string $address,
        string $title = 'Letters',
        Place $place = Place::Repository,
    ): Subscription {
        $feed = FeedAddress::tryFrom($address) ?? throw new \LogicException();

        return new Subscription(
            $feed,
            $title,
            null,
            new \DateTimeImmutable('2026-11-20 10:00:00'),
            Copies::one($place, $feed->recordKey()),
        );
    }
}
