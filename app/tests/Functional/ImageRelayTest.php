<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Article\ImageAddress;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class ImageRelayTest extends WebTestCase
{
    use SignsInToRead;

    private const string IMAGE = 'https://blog.fake.test/images/a.png';

    public function testASignedImageIsRelayedAsAnImageThatRunsNothing(): void
    {
        FakeAtProtoNetwork::publish(
            self::IMAGE,
            body: (string) base64_decode(FakeAtProtoNetwork::AVATAR_PNG, strict: true),
            contentType: 'image/png',
        );
        $this->signInAndFollow();

        $this->client->request('GET', uri: self::address()->image(self::IMAGE));

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', expectedValue: 'image/png');
        self::assertResponseHeaderSame('X-Content-Type-Options', expectedValue: 'nosniff');
        static::assertStringContainsString(
            'sandbox',
            (string) $this->client->getResponse()->headers->get('Content-Security-Policy'),
        );
        static::assertStringContainsString(
            'private',
            (string) $this->client->getResponse()->headers->get('Cache-Control'),
        );
    }

    public function testAnAddressThatRssBaseDidNotSignIsNotFetched(): void
    {
        $this->signInAndFollow();
        $signed = self::address()->image(self::IMAGE);

        $this->client->request('GET', uri: str_replace('a.png', replace: 'b.png', subject: $signed));
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', uri: '/images?url=' . rawurlencode(self::IMAGE));
        self::assertResponseStatusCodeSame(404);

        static::assertSame(
            [],
            array_filter(FakeAtProtoNetwork::requests(), static fn(string $request): bool => str_contains(
                $request,
                '/images/',
            )),
        );
    }

    public function testAnAnswerThatIsNoImageIsRefused(): void
    {
        FakeAtProtoNetwork::publish(self::IMAGE, body: '<script>alert(1)</script>', contentType: 'text/html');
        $this->signInAndFollow();

        $this->client->request('GET', uri: self::address()->image(self::IMAGE));

        self::assertResponseStatusCodeSame(404);
        static::assertSame('', (string) $this->client->getResponse()->getContent());
    }

    public function testAnIconThatTheSiteDoesNotServeIsTheNeutralIcon(): void
    {
        $this->signInAndFollow();

        $this->client->request('GET', uri: self::address()->icon('https://blog.fake.test/favicon.ico'));

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', expectedValue: 'image/svg+xml');
        static::assertStringStartsWith('<svg', (string) $this->client->getResponse()->getContent());
    }

    public function testAnAccountThatAsksForTooManyImagesWaits(): void
    {
        FakeAtProtoNetwork::publish(self::IMAGE, body: 'png', contentType: 'image/png');
        $this->signInAndFollow();
        $limiter = self::getContainer()->get('limiter.images');
        static::assertInstanceOf(RateLimiterFactoryInterface::class, $limiter);
        $limiter->create(FakeAtProtoNetwork::ALICE_DID)->consume(600);

        $this->client->request('GET', uri: self::address()->image(self::IMAGE));

        self::assertResponseStatusCodeSame(429);
    }

    public function testAVisitorWhoIsNotSignedInGetsNoImage(): void
    {
        $this->client->request('GET', uri: self::address()->image(self::IMAGE));

        self::assertResponseRedirects();
        static::assertSame([], FakeAtProtoNetwork::requests());
    }

    public function testAReaderWhoSignsOutWhileAnImageLoadsStaysSignedOut(): void
    {
        $this->signInAndFollow();
        $session = $this->sessionFile();
        FakeAtProtoNetwork::publish(
            self::IMAGE,
            body: (static function () use ($session): \Generator {
                // Another tab of the reader signs out while the relay waits for the site.
                unlink($session);
                yield 'png';
            })(),
            contentType: 'image/png',
        );

        $this->client->request('GET', uri: self::address()->image(self::IMAGE));
        self::assertResponseIsSuccessful();

        $this->client->followRedirects(false);
        $this->client->request('GET', uri: '/feeds');
        self::assertResponseRedirects('/login');
    }

    public function testTheTokensThatRefreshWhenAnImageLoadsReachTheBrowser(): void
    {
        FakeAtProtoNetwork::publish(self::IMAGE, body: 'png', contentType: 'image/png');
        FakeAuthorizationServer::issueAccessTokensFor(0);
        $this->signInAndFollow();
        $session = $this->sessionFile();

        $this->client->request('GET', uri: self::address()->image(self::IMAGE));

        self::assertResponseIsSuccessful();
        static::assertNotSame($session, $this->sessionFile());
    }

    /**
     * Where the test session of the reader lives, under the id that the browser holds.
     */
    private function sessionFile(): string
    {
        $cookie = $this->client->getCookieJar()->get('MOCKSESSID');
        static::assertNotNull($cookie);
        $cacheDir = self::getContainer()->getParameter('kernel.cache_dir');
        static::assertIsString($cacheDir);

        return "{$cacheDir}/sessions/{$cookie->getValue()}.mocksess";
    }

    private static function address(): ImageAddress
    {
        $address = self::getContainer()->get(ImageAddress::class);
        static::assertInstanceOf(ImageAddress::class, $address);

        return $address;
    }
}
