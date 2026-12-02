<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Log\RedactSiteAddress;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerAwareInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * The entries come from the real HTTP client of Symfony, or are written as it writes them: the mock client of the tests
 * writes none.
 */
final class RedactSiteAddressTest extends KernelTestCase
{
    private const string SECRET_FEED = 'https://letters.example/feed.xml?token=s3cr3t';

    private TestHandler $handler;

    private Logger $logger;

    protected function setUp(): void
    {
        $logger = self::getContainer()->get('monolog.logger.http_client');
        static::assertInstanceOf(Logger::class, $logger);
        $this->handler = new TestHandler();
        $logger->pushHandler($this->handler);
        $this->logger = $logger;
    }

    public function testTheRealClientLeavesTheAddressOfAFeedThatFailsOut(): void
    {
        $client = HttpClient::create();
        static::assertInstanceOf(LoggerAwareInterface::class, $client);
        $client->setLogger($this->logger);

        try {
            // The discard port, which nothing listens to: the request fails as a feed that does not answer.
            $client->request('GET', url: 'http://127.0.0.1:9/feed.xml?token=s3cr3t')->getStatusCode();
            static::fail('Nothing should answer on the discard port.');
        } catch (TransportExceptionInterface) {
            static::assertSame('Request: "GET [site address]"', $this->handler->getRecords()[0]->message ?? null);
            static::assertStringNotContainsString(
                's3cr3t',
                (string) json_encode(array_map(
                    static fn($record): array => $record->toArray(),
                    $this->handler->getRecords(),
                )),
            );
        }
    }

    public function testTheRequestOfAFeedLeavesItsAddressOut(): void
    {
        $this->logger->info(\sprintf('Request: "GET %s"', self::SECRET_FEED));

        static::assertSame('Request: "GET [site address]"', $this->handler->getRecords()[0]->message);
    }

    public function testTheResponseOfAFeedLeavesItsAddressOutOfTheContextToo(): void
    {
        $this->logger->info('Response: "{http_code} {url}" {total_time} seconds', [
            'http_code' => 200,
            'url' => self::SECRET_FEED,
            'total_time' => 0.2,
        ]);

        $record = $this->handler->getRecords()[0];
        static::assertSame(RedactSiteAddress::REDACTED, $record->context['url']);
        static::assertSame(200, $record->context['http_code']);
        static::assertStringNotContainsString('s3cr3t', (string) json_encode($record->toArray()));
    }

    public function testARedirectionLeavesBothAddressesOut(): void
    {
        $this->logger->info('Redirecting: "301 https://letters.example/new-feed.xml?token=s3cr3t"');

        static::assertSame('Redirecting: "301 [site address]"', $this->handler->getRecords()[0]->message);
    }

    #[DataProvider('feedsUnderProtocolDirectories')]
    public function testAFeedUnderADirectoryOfTheProtocolLeavesItsAddressOut(string $address): void
    {
        $this->logger->info(\sprintf('Request: "GET %s"', $address));

        static::assertSame('Request: "GET [site address]"', $this->handler->getRecords()[0]->message);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function feedsUnderProtocolDirectories(): iterable
    {
        yield 'oauth' => ['https://letters.example/oauth/feed.xml?token=s3cr3t'];
        yield 'xrpc' => ['https://letters.example/xrpc/feed.xml?token=s3cr3t'];
        yield '.well-known' => ['https://letters.example/.well-known/feed?token=s3cr3t'];
        yield 'deeper than a call' => ['https://letters.example/oauth/token/feed.xml?token=s3cr3t'];
    }

    #[DataProvider('protocolCalls')]
    public function testTheCallsOfAtProtocolKeepTheirAddress(string $address): void
    {
        $this->logger->info(\sprintf('Request: "GET %s"', $address));

        static::assertSame(\sprintf('Request: "GET %s"', $address), $this->handler->getRecords()[0]->message);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function protocolCalls(): iterable
    {
        yield 'XRPC' => ['https://pds.example/xrpc/com.atproto.repo.listRecords?repo=did:plc:abc&limit=100'];
        yield 'DID document of a did:web' => ['https://alice.example/.well-known/did.json'];
        yield 'handle' => ['https://alice.example/.well-known/atproto-did'];
        yield 'protected resource' => ['https://pds.example/.well-known/oauth-protected-resource'];
        yield 'authorization server metadata' => ['https://auth.example/.well-known/oauth-authorization-server'];
        yield 'pushed authorization request' => ['https://auth.example/oauth/par'];
        yield 'token' => ['https://auth.example/oauth/token'];
        yield 'hub of RssBase' => ['https://rssbase.example/.well-known/mercure'];
        yield 'PLC directory' => ['https://plc.directory/did:plc:abc'];
    }
}
