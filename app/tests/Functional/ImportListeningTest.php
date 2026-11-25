<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeJwt;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * "Subscriptions" listens for the end of an import for a window that the login opens, whatever the renders that follow.
 */
final class ImportListeningTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use SignsInThroughTheFakeProvider;

    /** Seconds between the expiry the test computes and the one of the token, signed a moment before. */
    private const int LEEWAY = 2;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->client = static::createClient();
    }

    public function testTheTokenOfALaterRenderExpiresWithTheWindowOfTheLogin(): void
    {
        $clock = self::mockTime(new \DateTimeImmutable('-60 seconds'));
        $this->signIn();
        $clock->sleep(60);

        $this->client->request('GET', uri: '/subscriptions');

        // The login opened the window a minute ago: the token does not last two minutes more.
        static::assertEqualsWithDelta(time() + 60, self::expiryOf($this->subscriberCookie()), self::LEEWAY);
    }

    public function testThePageStopsListeningOnceTheWindowHasPassed(): void
    {
        $clock = self::mockTime(new \DateTimeImmutable('-121 seconds'));
        $this->signIn();
        $clock->sleep(121);

        $this->client->request('GET', uri: '/subscriptions');

        static::assertSame('live', $this->client->getCrawler()->filter('[data-test="feeds"]')->attr('data-controller'));
        static::assertNull($this->subscriberCookie());
    }

    private function signIn(): void
    {
        self::answer(
            $this->client,
            self::submitHandle($this->client, FakeAtProtoNetwork::ALICE),
            FakeAtProtoNetwork::ALICE_DID,
        );
    }

    private function subscriberCookie(): ?Cookie
    {
        return array_find(
            $this->client->getResponse()->headers->getCookies(),
            static fn(Cookie $cookie): bool => 'mercure_access_token' === $cookie->getName(),
        );
    }

    private static function expiryOf(?Cookie $cookie): ?float
    {
        return FakeJwt::expiry((string) $cookie?->getValue());
    }
}
