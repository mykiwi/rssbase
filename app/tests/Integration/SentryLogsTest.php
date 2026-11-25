<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\Fake\FakeSentryTransport;
use Psr\Log\LoggerInterface;
use Sentry\Logs\LogLevel;
use Sentry\Severity;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Service\ResetInterface;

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

    public function testEntriesWithoutAnErrorStayOutOfSentry(): void
    {
        $this->logger('logger')->warning('A reading of a feed did not start.', ['did' => self::DID]);
        $this->sendTheLogs();

        static::assertSame([], FakeSentryTransport::events());
        static::assertSame([], FakeSentryTransport::logs());
    }

    public function testTheEntriesBeforeAnErrorReachTheLogsOfSentryWithTheirChannelAndContext(): void
    {
        $this->logger('logger')->debug('An import of Skyreader started.', ['did' => self::DID]);
        $this->logger('logger')->error('An import of Skyreader stays partial.');
        $this->sendTheLogs();

        static::assertSame(
            ['An import of Skyreader started.', 'An import of Skyreader stays partial.'],
            FakeSentryTransport::logMessages(),
        );
        $started = FakeSentryTransport::logs()[0];
        static::assertEquals(LogLevel::debug(), $started->getLevel());
        static::assertSame('app', $started->attributes()->get('channel')?->getValue());
        static::assertSame(self::DID, $started->attributes()->get('did')?->getValue());
    }

    public function testAnErrorSendsOnlyTheEntriesOfItsOwnRequest(): void
    {
        $this->logger('logger')->info('A request without an error.');
        $this->resetTheServices();
        $this->logger('logger')->error('A request with an error.');
        $this->resetTheServices();
        $this->logger('logger')->info('The next request.');
        $this->sendTheLogs();

        static::assertSame(['A request with an error.'], FakeSentryTransport::logMessages());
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

    /**
     * What FrankenPHP does between two requests and the worker of Messenger between two messages.
     */
    private function resetTheServices(): void
    {
        $resetter = self::getContainer()->get('services_resetter');
        static::assertInstanceOf(ResetInterface::class, $resetter);
        $resetter->reset();
    }

    private function logger(string $id): LoggerInterface
    {
        $logger = self::getContainer()->get($id);
        static::assertInstanceOf(LoggerInterface::class, $logger);

        return $logger;
    }
}
