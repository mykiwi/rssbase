<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Sentry\DataCollection\DataCollectionPolicy;
use Sentry\DataCollection\HttpMessageType;
use Sentry\DataCollection\HttpUrlCollector;
use Sentry\State\HubInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * What Sentry joins of a request to an event, read from the policy of the configured client. The integration of the
 * request cannot be observed in a functional test: the SDK binds it once per process, to the kernel of the first test.
 */
final class SentryDataCollectionTest extends KernelTestCase
{
    public function testAnEventJoinsNeitherTheUserNorTheQueryNorTheBodyOfTheRequest(): void
    {
        $policy = $this->policy();

        static::assertFalse($policy->shouldCollectUserInfo());
        static::assertNull(HttpUrlCollector::collectQueryString($policy, queryString: 'code=code-1&state=s&iss=i'));
        static::assertSame('http://localhost/oauth/callback', HttpUrlCollector::collect(
            $policy,
            HttpMessageType::incomingRequest(),
            url: 'http://localhost/oauth/callback?code=code-1&state=s',
        ));
        static::assertNull($policy->getHttpBodyLimit(HttpMessageType::incomingRequest()));
    }

    private function policy(): DataCollectionPolicy
    {
        $hub = self::getContainer()->get(HubInterface::class);
        static::assertInstanceOf(HubInterface::class, $hub);

        return DataCollectionPolicy::fromHub($hub);
    }
}
