<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeDirectory;
use App\Tests\ResetsRateLimiters;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class AvatarTest extends WebTestCase
{
    use ResetsRateLimiters;

    private const string ALICE_AVATAR =
        '/avatars/' . FakeAtProtoNetwork::ALICE_DID . '/' . FakeAtProtoNetwork::ALICE_AVATAR_CID;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
    }

    public function testTheThumbnailComesFromTheCdnAndCannotRunAnything(): void
    {
        $client = static::createClient();
        $client->request('GET', uri: self::ALICE_AVATAR);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', expectedValue: 'image/png');
        self::assertResponseHeaderSame('X-Content-Type-Options', expectedValue: 'nosniff');
        self::assertResponseHeaderSame('Content-Security-Policy', expectedValue: "default-src 'none'; sandbox");
        static::assertStringContainsString(
            'max-age=604800',
            (string) $client->getResponse()->headers->get('Cache-Control'),
        );
        static::assertSame(
            base64_decode(FakeAtProtoNetwork::AVATAR_PNG, strict: true),
            $client->getInternalResponse()->getContent(),
        );
        static::assertSame(
            ['GET ' . FakeDirectory::thumbnailUrl(FakeAtProtoNetwork::ALICE_DID, FakeAtProtoNetwork::ALICE_AVATAR_CID)],
            FakeAtProtoNetwork::requests(),
        );
    }

    #[TestWith(['/avatars/not-a-did/bafkreialiceavatar'])]
    #[TestWith(['/avatars/' . FakeAtProtoNetwork::ALICE_DID . '/BAFKREIUPPERCASE'])]
    #[TestWith(['/avatars/' . FakeAtProtoNetwork::ALICE_DID . '/short'])]
    #[TestWith(['/avatars/' . FakeAtProtoNetwork::ALICE_DID . '/bafkrei..%2F..%2Fevil'])]
    public function testAnAddressThatIsNotADidAndACidIsNotFoundWithoutAnyRequest(string $uri): void
    {
        $client = static::createClient();
        $client->request('GET', uri: $uri);

        self::assertResponseStatusCodeSame(404);
        static::assertSame([], FakeAtProtoNetwork::requests());
    }

    #[TestWith(['missing'])]
    #[TestWith(['not an image'])]
    #[TestWith(['unreachable'])]
    public function testACdnThatGivesNoImageLeavesTheNeutralImageForAShortTime(string $failure): void
    {
        $avatar = FakeDirectory::thumbnailUrl(FakeAtProtoNetwork::ALICE_DID, FakeAtProtoNetwork::ALICE_AVATAR_CID);
        match ($failure) {
            'missing' => FakeAtProtoNetwork::publish($avatar, body: '', status: 404, contentType: 'text/plain'),
            'not an image' => FakeAtProtoNetwork::publish(
                $avatar,
                body: '<script>alert(1)</script>',
                contentType: 'text/html',
            ),
            default => FakeAtProtoNetwork::makeUnreachable('cdn.bsky.app'),
        };

        $client = static::createClient();
        $client->request('GET', uri: self::ALICE_AVATAR);

        self::assertNeutralImage($client->getResponse()->headers->all());
    }

    public function testPastTheLimitOfAnAddressTheNeutralImageIsServedWithoutAnyRequest(): void
    {
        $client = static::createClient();
        $limiter = static::getContainer()->get('limiter.avatars');
        static::assertInstanceOf(RateLimiterFactoryInterface::class, $limiter);
        $limiter->create('127.0.0.1')->consume(300);

        $client->request('GET', uri: self::ALICE_AVATAR);

        self::assertNeutralImage($client->getResponse()->headers->all());
        static::assertSame([], FakeAtProtoNetwork::requests());
    }

    /**
     * @param array<array-key, list<?string>> $headers
     */
    private static function assertNeutralImage(array $headers): void
    {
        self::assertResponseIsSuccessful();
        static::assertSame(['image/svg+xml'], $headers['content-type'] ?? null);
        static::assertSame(['max-age=300, public'], $headers['cache-control'] ?? null);
        static::assertSame(["default-src 'none'; sandbox"], $headers['content-security-policy'] ?? null);
    }
}
