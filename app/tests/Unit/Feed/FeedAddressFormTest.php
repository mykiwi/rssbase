<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\Feed\FeedAddress;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FeedAddressFormTest extends TestCase
{
    /**
     * A typed address and a link found in a page reach the same form, that of the WHATWG URL Standard.
     */
    #[TestWith(['https://Example.com/feed/', 'https://example.com/feed/'])]
    #[TestWith(['https://bücher.example/feed', 'https://xn--bcher-kva.example/feed'])]
    #[TestWith(['https://example.com/blog/../feed', 'https://example.com/feed'])]
    #[TestWith(['https://example.com/é?q=é#top', 'https://example.com/%C3%A9?q=%C3%A9#top'])]
    public function testTheAddressIsKeptInTheFormOfTheUrlStandard(string $given, string $kept): void
    {
        static::assertSame($kept, (string) FeedAddress::tryFrom($given));
    }

    #[TestWith(['https://bücher.example/feed', 'https://xn--bcher-kva.example/feed'])]
    #[TestWith(['https://example.com/blog/../feed', 'https://example.com/feed'])]
    #[TestWith(['https://example.com/é', 'https://example.com/%C3%A9'])]
    public function testTheFormsOfOneAddressShareItsKey(string $address, string $sameAddress): void
    {
        static::assertSame(self::keyOf($sameAddress), self::keyOf($address));
    }

    private static function keyOf(string $address): string
    {
        $feed = FeedAddress::tryFrom($address);
        static::assertNotNull($feed);

        return $feed->recordKey();
    }
}
