<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Log\RedactSiteAddress;
use App\Tests\Fake\FakeSentryTransport;
use Sentry\SentryBundle\Tracing\HttpClient\TraceableHttpClient;
use Sentry\State\HubInterface;
use Sentry\Tracing\Span;
use Sentry\Tracing\TransactionContext;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The spans of the HTTP client in the transactions that reach Sentry, kept by FakeSentryTransport. In production, the
 * bundle wraps the transport of every client with TraceableHttpClient; the scoped clients of the tests answer with
 * the fake network before it, so the test wraps a client itself.
 */
final class SentryTracesTest extends KernelTestCase
{
    private const string FEED = 'https://letter.fake.test/feed?token=s3cr3t#top';

    private const string PDS_CALL = 'https://pds.fake.test/xrpc/com.atproto.repo.listRecords';

    /** @var list<array<string, list<string>>> */
    private array $sentHeaders = [];

    protected function setUp(): void
    {
        FakeSentryTransport::reset();
    }

    public function testARequestToASiteLeavesItsAddressOutOfItsSpanAndARequestOfAtProtocolKeepsIt(): void
    {
        $this->inATransaction(static function (TraceableHttpClient $client): void {
            $client->request('GET', self::FEED, ['max_redirects' => 0])->getHeaders(throw: false);
            $client->request('GET', self::PDS_CALL . '?repo=did:plc:bob')->getHeaders(throw: false);
        });

        $spans = $this->httpSpans();
        static::assertSame(
            ['GET ' . RedactSiteAddress::REDACTED, 'GET ' . self::PDS_CALL],
            array_map(static fn(Span $span): ?string => $span->getDescription(), $spans),
        );
        $siteSpan = (string) json_encode($spans[0]->getData(), \JSON_UNESCAPED_SLASHES);
        static::assertStringNotContainsString('letter.fake.test', $siteSpan);
        static::assertStringNotContainsString('s3cr3t', $siteSpan);
        static::assertStringNotContainsString('top', $siteSpan);
        static::assertSame(self::PDS_CALL, $spans[1]->getData('http.url'));
    }

    public function testTheRequestsCarryNoHeaderOfSentry(): void
    {
        $this->inATransaction(static function (TraceableHttpClient $client): void {
            $client->request('GET', self::PDS_CALL)->getHeaders(throw: false);
        });

        static::assertCount(1, $this->sentHeaders);
        static::assertArrayNotHasKey('sentry-trace', $this->sentHeaders[0]);
        static::assertArrayNotHasKey('baggage', $this->sentHeaders[0]);
    }

    /**
     * @param \Closure(TraceableHttpClient): void $requests
     */
    private function inATransaction(\Closure $requests): void
    {
        $hub = self::getContainer()->get(HubInterface::class);
        static::assertInstanceOf(HubInterface::class, $hub);
        $site = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            /** @var array<string, list<string>> $headers */
            $headers = $options['normalized_headers'] ?? [];
            $this->sentHeaders[] = $headers;

            return (
                str_starts_with($url, 'https://letter.fake.test/')
                    ? new MockResponse('', [
                        'http_code' => 301,
                        'response_headers' => ['location' => 'https://letter.fake.test/moved?token=s3cr3t'],
                    ])
                    : new MockResponse('{"records": []}')
            );
        });

        $transaction = $hub->startTransaction(TransactionContext::make()->setName('test')->setOp('test'));
        $hub->setSpan($transaction);
        $requests(new TraceableHttpClient($site, $hub));
        $transaction->finish();
        $hub->setSpan(null);
    }

    /**
     * @return list<Span>
     */
    private function httpSpans(): array
    {
        $transactions = FakeSentryTransport::transactions();
        static::assertCount(1, $transactions);

        return array_values(array_filter(
            $transactions[0]->getSpans(),
            static fn(Span $span): bool => 'http.client' === $span->getOp(),
        ));
    }
}
