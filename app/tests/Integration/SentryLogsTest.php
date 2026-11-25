<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\Fake\FakeSentryTransport;
use Psr\Log\LoggerInterface;
use Sentry\Logs\LogLevel;
use Sentry\Severity;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The entries of the logs that reach Sentry, kept by FakeSentryTransport.
 */
final class SentryLogsTest extends KernelTestCase
{
    private const string DID = 'did:plc:bob234567abcdefghijklmno';

    protected function setUp(): void
    {
        FakeSentryTransport::reset();
    }

    public function testAnErrorOfTheApplicationReachesSentryWithoutItsContext(): void
    {
        $exception = new \RuntimeException('The provider did not answer.');

        $this->logger('logger')->error('An import of Skyreader stays partial.', [
            'did' => self::DID,
            'exception' => $exception,
        ]);

        $events = FakeSentryTransport::events();
        static::assertCount(1, $events);
        static::assertSame('An import of Skyreader stays partial.', $events[0]->getMessage());
        static::assertEquals(Severity::error(), $events[0]->getLevel());
        static::assertSame(\RuntimeException::class, $events[0]->getExceptions()[0]->getType());
        static::assertStringNotContainsString(self::DID, (string) json_encode($events[0]->getExtra()));
    }

    public function testAnEntryOfAnyLevelReachesTheLogsOfSentryWithItsChannelAndContext(): void
    {
        $this->logger('logger')->debug('An import of Skyreader started.', ['did' => self::DID]);
        $this->sendTheLogs();

        static::assertSame([], FakeSentryTransport::events());
        $logs = FakeSentryTransport::logs();
        static::assertCount(1, $logs);
        static::assertSame('An import of Skyreader started.', $logs[0]->getBody());
        static::assertEquals(LogLevel::debug(), $logs[0]->getLevel());
        static::assertSame('app', $logs[0]->attributes()->get('channel')?->getValue());
        static::assertSame(self::DID, $logs[0]->attributes()->get('did')?->getValue());
    }

    public function testAnErrorOfAnotherChannelIsLeftToTheListenersOfTheBundle(): void
    {
        $this->logger('monolog.logger.request')->critical('Uncaught PHP Exception RuntimeException.', [
            'exception' => new \RuntimeException('A failure.'),
        ]);
        $this->sendTheLogs();

        static::assertSame([], FakeSentryTransport::events());
        static::assertSame([], FakeSentryTransport::logs());
    }

    /**
     * What the end of a request, of a command or of a message of the worker does.
     */
    private function sendTheLogs(): void
    {
        \Sentry\logger()->flush();
    }

    private function logger(string $id): LoggerInterface
    {
        $logger = self::getContainer()->get($id);
        static::assertInstanceOf(LoggerInterface::class, $logger);

        return $logger;
    }
}
