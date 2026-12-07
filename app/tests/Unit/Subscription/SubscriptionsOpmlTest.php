<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription;

use App\Feed\FeedAddress;
use App\Subscription\Categories;
use App\Subscription\Copies;
use App\Subscription\Import\OpmlFeed;
use App\Subscription\Import\OpmlFile;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Subscription\SubscriptionsOpml;
use PHPUnit\Framework\TestCase;

final class SubscriptionsOpmlTest extends TestCase
{
    public function testAFeedShowsInTheFolderOfEachOfItsCategoriesAndAFeedWithoutOneInTheBody(): void
    {
        $opml = SubscriptionsOpml::of(
            [
                self::subscription('https://a.fake.test/feed.xml', ['Sport', 'News']),
                self::subscription('https://b.fake.test/feed.xml', []),
                self::subscription('https://c.fake.test/feed.xml', ['sport']),
            ],
            'Kept by RssBase',
            new \DateTimeImmutable('2026-12-07'),
        );

        $file = OpmlFile::read($opml) ?? static::fail('The export is not OPML.');
        static::assertSame(
            [
                ['https://b.fake.test/feed.xml', null, []],
                ['https://a.fake.test/feed.xml', 'News', ['News', 'Sport']],
                ['https://c.fake.test/feed.xml', 'Sport', ['Sport']],
            ],
            array_map(static fn(OpmlFeed $feed): array => [
                $feed->address->value,
                $feed->folder,
                $feed->folders,
            ], $file->feeds),
        );
    }

    /**
     * @param list<string> $categories
     */
    private static function subscription(string $feed, array $categories): Subscription
    {
        $address = FeedAddress::tryFrom($feed) ?? throw new \LogicException();

        return new Subscription(
            $address,
            null,
            null,
            new \DateTimeImmutable('2026-11-20'),
            Copies::one(Place::Local, $address->recordKey()),
            null,
            Categories::of($categories),
        );
    }
}
