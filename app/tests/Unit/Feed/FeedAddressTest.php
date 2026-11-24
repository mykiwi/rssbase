<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\Feed\FeedAddress;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FeedAddressTest extends TestCase
{
    /**
     * The vectors of lexicons/README.md, computed apart from this code.
     */
    #[TestWith(['https://example.com/feed.xml', 'oeplh4fmdjgeugnqnhkdvr247dwrajxg4k5jt6rbyf3egvjho2qq'])]
    #[TestWith(['https://example.com/blog/feed?format=atom', '2lx2qrj2wwsj2umavs2j2s45ablepsixepl2wwrfa2mfy2yijnjq'])]
    public function testTheKeyIsTheOneTheLexiconDocuments(string $address, string $key): void
    {
        static::assertSame($key, self::keyOf($address));
    }

    #[TestWith(['http://example.com/feed.xml'])]
    #[TestWith(['https://Example.com:443/feed.xml/#top'])]
    #[TestWith(['HTTPS://EXAMPLE.COM/feed.xml//'])]
    #[TestWith(['http://example.com:80/feed.xml'])]
    public function testAddressesOfOneFeedShareItsKey(string $address): void
    {
        static::assertSame(self::keyOf('https://example.com/feed.xml'), self::keyOf($address));
    }

    public function testASiteWithoutPathIsItsRoot(): void
    {
        static::assertSame(self::keyOf('https://example.com/'), self::keyOf('https://example.com'));
    }

    #[TestWith(['https://example.com/feed.xml?format=atom'])]
    #[TestWith(['https://example.com:8443/feed.xml'])]
    #[TestWith(['http://example.com:443/feed.xml'])]
    #[TestWith(['https://example.com/Feed.xml'])]
    #[TestWith(['https://www.example.com/feed.xml'])]
    public function testTheseAddressesNameAnotherFeed(string $address): void
    {
        static::assertNotSame(self::keyOf('https://example.com/feed.xml'), self::keyOf($address));
    }

    public function testTheKeyHasTheSyntaxOfARecordKey(): void
    {
        static::assertMatchesRegularExpression('/^[a-z2-7]{52}$/', self::keyOf('https://example.org/atom'));
    }

    public function testTheAddressIsKeptAsItWasGiven(): void
    {
        static::assertSame('https://Example.com/feed/', (string) FeedAddress::tryFrom('https://Example.com/feed/'));
    }

    #[TestWith(['ftp://example.com/feed.xml'])]
    #[TestWith(['example.com/feed.xml'])]
    #[TestWith(['/feed.xml'])]
    #[TestWith(['https:///feed.xml'])]
    #[TestWith(['mailto:feeds@example.com'])]
    #[TestWith(['https://example.com/my feed.xml'])]
    #[TestWith(["https://example.com/feed.xml\n"])]
    public function testThisIsNotTheAddressOfAFeed(string $address): void
    {
        static::assertNull(FeedAddress::tryFrom($address));
    }

    #[TestWith(['https://reader:secret@example.com/feed.xml'])]
    #[TestWith(['https://reader@example.com/feed.xml'])]
    public function testAnAddressWithCredentialsIsRefusedAsTheRecordIsPublic(string $address): void
    {
        static::assertNull(FeedAddress::tryFrom($address));
    }

    public function testAnAddressLongerThanTheLexiconAllowsIsRefused(): void
    {
        $address = 'https://example.com/' . str_repeat('a', times: 2048 - \strlen('https://example.com/'));

        static::assertNotNull(FeedAddress::tryFrom($address));
        static::assertNull(FeedAddress::tryFrom("{$address}a"));
    }

    private static function keyOf(string $address): string
    {
        $feed = FeedAddress::tryFrom($address);
        static::assertNotNull($feed);

        return $feed->recordKey();
    }
}
