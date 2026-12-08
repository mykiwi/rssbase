<?php

declare(strict_types=1);

namespace App\Tests\Unit\AtProto;

use App\AtProto\CachedDnsHttpClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class CachedDnsHttpClientTest extends TestCase
{
    private const string ADDRESS = '93.184.215.14';

    /** @var list<string> the hosts asked to the resolver */
    private array $lookups = [];

    /** @var list<array<array-key, mixed>> the addresses that reached the transport, by request */
    private array $resolved = [];

    /**
     * Behind NoPrivateNetworkHttpClient, as in production.
     */
    public function testAHostFoundOnceServesTheRequestsThatFollow(): void
    {
        $client = $this->cached(new NoPrivateNetworkHttpClient($this->transport()), [self::ADDRESS]);

        $client->request('GET', url: 'https://pds.fake.test/xrpc/a')->getStatusCode();
        $client->request('GET', url: 'https://pds.fake.test/xrpc/b')->getStatusCode();

        static::assertSame(['pds.fake.test'], $this->lookups);
        static::assertSame([['pds.fake.test' => self::ADDRESS], ['pds.fake.test' => self::ADDRESS]], $this->resolved);
    }

    public function testAKeptAddressInAPrivateNetworkIsStillRefused(): void
    {
        $client = $this->cached(new NoPrivateNetworkHttpClient($this->transport()), ['127.0.0.1']);

        $this->expectException(TransportExceptionInterface::class);

        $client->request('GET', url: 'https://pds.fake.test/')->getStatusCode();
    }

    public function testAHostThatDoesNotResolveIsAskedAgainAndLeftToTheClient(): void
    {
        $client = $this->cached($this->transport(), false);

        $client->request('GET', url: 'https://pds.fake.test/')->getStatusCode();
        $client->request('GET', url: 'https://pds.fake.test/')->getStatusCode();

        static::assertSame(['pds.fake.test', 'pds.fake.test'], $this->lookups);
        static::assertSame([[], []], $this->resolved);
    }

    public function testAnAddressThatTheRequestGivesIsNotLookedUp(): void
    {
        $client = $this->cached($this->transport(), [self::ADDRESS]);

        $client->request('GET', url: 'https://93.184.215.15/')->getStatusCode();
        $client->request('GET', url: 'https://pds.fake.test/', options: [
            'resolve' => ['pds.fake.test' => '93.184.215.16'],
        ])->getStatusCode();

        static::assertSame([], $this->lookups);
        static::assertSame([[], ['pds.fake.test' => '93.184.215.16']], $this->resolved);
    }

    /**
     * @param list<string>|false $addresses what the resolver answers
     */
    private function cached(HttpClientInterface $client, array|false $addresses): HttpClientInterface
    {
        return new CachedDnsHttpClient($client, new ArrayAdapter(), function (string $host) use (
            $addresses,
        ): array|false {
            $this->lookups[] = $host;

            return $addresses;
        });
    }

    private function transport(): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->resolved[] = \is_array($options['resolve'] ?? null) ? $options['resolve'] : [];

            return new MockResponse();
        });
    }
}
