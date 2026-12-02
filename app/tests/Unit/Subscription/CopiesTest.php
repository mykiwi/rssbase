<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription;

use App\Feed\FeedAddress;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Subscription\SubscriptionList;
use PHPUnit\Framework\TestCase;

final class CopiesTest extends TestCase
{
    public function testAPrivateCopyWinsOverAPublicOneAndBothAreKept(): void
    {
        $list = SubscriptionList::combined([
            self::subscription(Place::Repository, created: '2026-11-20'),
            self::subscription(Place::Space, created: '2026-11-22'),
        ]);

        static::assertCount(1, $list);
        static::assertSame(Place::Space, $list[0]->copies->place());
        static::assertSame('2026-11-20', $list[0]->createdAt->format('Y-m-d'));
        static::assertSame([$list[0]->key()], $list[0]->copies->keysIn(Place::Repository));
        static::assertSame([$list[0]->key()], $list[0]->copies->keysIn(Place::Space));
    }

    public function testTheLibraryWinsOverRssBase(): void
    {
        $copies = Copies::one(Place::Local, key: 'a')->with(Copies::one(Place::Space, key: 'a'));

        static::assertSame(Place::Space, $copies->place());
        static::assertSame(Place::Repository, Copies::one(Place::Repository, key: 'a')->place());
        static::assertSame(Place::Local, Copies::one(Place::Local, key: 'a')->place());
    }

    public function testACopyMovedToAnotherPlaceKeepsItsTitleAndItsDate(): void
    {
        $moved = self::subscription(Place::Repository, created: '2026-11-20')->in(Place::Space);

        static::assertSame(Place::Space, $moved->copies->place());
        static::assertSame([], $moved->copies->keysIn(Place::Repository));
        static::assertSame('The Blog', $moved->title);
        static::assertSame('2026-11-20', $moved->createdAt->format('Y-m-d'));
    }

    private static function subscription(Place $place, string $created): Subscription
    {
        $feed = FeedAddress::tryFrom('https://blog.example/feed.xml') ?? throw new \LogicException();

        return new Subscription(
            $feed,
            'The Blog',
            null,
            new \DateTimeImmutable($created),
            Copies::one($place, $feed->recordKey()),
        );
    }
}
