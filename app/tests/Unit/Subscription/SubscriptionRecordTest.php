<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription;

use App\AtProto\JsonObject;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Subscription\SubscriptionRecord;
use PHPUnit\Framework\TestCase;

final class SubscriptionRecordTest extends TestCase
{
    private const array VALUE = [
        '$type' => Subscription::COLLECTION,
        'feedUrl' => 'https://blog.example/feed.xml',
        'siteUrl' => 'https://blog.example/',
        'title' => 'The Blog',
        'customTitle' => 'My blog',
        'tags' => ['Tech', 'tech', 'Art'],
        'createdAt' => '2026-11-20T10:00:00.000Z',
        'source' => 'opml',
        'externalRef' => ['nested' => [1, 2]],
    ];

    public function testWritingARecordAgainKeepsTheFieldsThatAnotherClientWrote(): void
    {
        $subscription = self::read(self::VALUE);

        static::assertSame(
            [
                'source' => 'opml',
                'externalRef' => ['nested' => [1, 2]],
                'feedUrl' => 'https://blog.example/feed.xml',
                'siteUrl' => 'https://blog.example/',
                'title' => 'The Blog',
                'customTitle' => 'My blog',
                'tags' => ['Art', 'Tech'],
                'createdAt' => '2026-11-20T10:00:00.000Z',
            ],
            SubscriptionRecord::value($subscription->in(Place::Space)),
        );
    }

    public function testTheChosenTitleWinsOverTheTitleOfTheFeed(): void
    {
        static::assertSame('My blog', self::read(self::VALUE)->displayTitle());
        static::assertSame('The Blog', self::read([...self::VALUE, 'customTitle' => ' '])->displayTitle());
        static::assertSame(
            'https://blog.example/feed.xml',
            self::read(['feedUrl' => self::VALUE['feedUrl'], 'createdAt' => self::VALUE['createdAt']])->displayTitle(),
        );
    }

    public function testMalformedCategoriesAreLeftOutWithoutLosingTheRecord(): void
    {
        $subscription = self::read([...self::VALUE, 'tags' => 'Tech']);

        static::assertSame([], $subscription->categories->names());
        static::assertArrayNotHasKey('tags', SubscriptionRecord::value($subscription));
        static::assertSame(['Tech'], self::read([...self::VALUE, 'tags' => [42, 'Tech', null]])->categories->names());
    }

    public function testARecordWithoutAddressOrDateIsNotASubscription(): void
    {
        static::assertNull(SubscriptionRecord::fromValue(new JsonObject([
            'createdAt' => self::VALUE['createdAt'],
        ]), Place::Repository));
        static::assertNull(SubscriptionRecord::fromValue(new JsonObject([
            'feedUrl' => self::VALUE['feedUrl'],
        ]), Place::Repository));
    }

    /**
     * @param array<string, mixed> $value
     */
    private static function read(array $value): Subscription
    {
        return (
            SubscriptionRecord::fromValue(new JsonObject($value), Place::Repository) ?? throw new \LogicException(
                'The record is not a subscription.',
            )
        );
    }
}
