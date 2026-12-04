<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Admin\FailForSentry;
use App\Admin\SentryTest;
use App\Admin\SentryTestException;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeSentryTransport;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\Severity;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The three failures that an administrator triggers on /admin/sentry, and the events they send, kept by
 * FakeSentryTransport.
 */
final class SentryTriggersTest extends WebTestCase
{
    use SignsInThroughTheFakeProvider;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->client = static::createClient();
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);
    }

    public function testAnExceptionShowsTheErrorPageAndSendsOneEvent(): void
    {
        $this->submit('exception');

        self::assertResponseStatusCodeSame(500);
        $event = $this->theOnlyEvent();
        static::assertContains(SentryTestException::class, self::exceptionTypes($event));
        static::assertSame('test-release', $event->getRelease());
        static::assertNull($event->getUser());
        static::assertSame([], self::frameVariables($event));
    }

    public function testAFailureInTheWorkerSendsOneEventOnceTheWorkerTakesIt(): void
    {
        $this->submit('worker');

        self::assertResponseRedirects('/admin/sentry');
        static::assertSame([], FakeSentryTransport::events());

        $this->consumeTheTestMessage();

        $event = $this->theOnlyEvent();
        static::assertContains(SentryTestException::class, self::exceptionTypes($event));
        static::assertSame('test-release', $event->getRelease());
        // The message has its transaction, failed, and the event of its failure belongs to the trace of the message.
        $transactions = array_values(array_filter(
            FakeSentryTransport::transactions(),
            static fn(Event $transaction): bool => FailForSentry::class === $transaction->getTransaction(),
        ));
        static::assertCount(1, $transactions);
        $trace = $transactions[0]->getContexts()['trace'] ?? [];
        static::assertSame('queue.process', $trace['op'] ?? null);
        static::assertSame('internal_error', $trace['status'] ?? null);
        static::assertSame($trace['trace_id'] ?? null, $event->getContexts()['trace']['trace_id'] ?? null);
        // The command runs without the console application, so only the worker sends the logs: the end of the
        // command does not.
        static::assertContains(
            'Worker stopped due to maximum count of {count} messages processed',
            FakeSentryTransport::logMessages(),
        );

        $this->client->followRedirect();
        self::assertSelectorTextSame(
            '[data-test="sentry-sent"]',
            text: 'The test message was sent. Its error arrives when the worker takes it.',
        );
    }

    public function testALoggedErrorSendsOneEvent(): void
    {
        $this->submit('log');

        self::assertResponseRedirects('/admin/sentry');
        $event = $this->theOnlyEvent();
        static::assertSame(SentryTest::Log->message(), $event->getMessage());
        static::assertEquals(Severity::error(), $event->getLevel());
        static::assertSame('test-release', $event->getRelease());
        static::assertContains(SentryTest::Log->message(), FakeSentryTransport::logMessages());

        $this->client->followRedirect();
        self::assertSelectorTextSame('[data-test="sentry-sent"]', text: 'The test error was logged.');
    }

    private function submit(string $test): void
    {
        $crawler = $this->client->request('GET', uri: '/admin/sentry');
        $this->client->submit($crawler->filter("[data-test=\"sentry-{$test}\"]")->form());
    }

    /**
     * The worker of production consumes the transport "async". The tests route the message to an in-memory transport,
     * which keeps it in the kernel of the last request. The command runs without the console application, whose boot
     * of that kernel would reset its services, and the transport with them.
     */
    private function consumeTheTestMessage(): void
    {
        $command = $this->client->getContainer()->get('console.command.messenger_consume_messages');
        static::assertInstanceOf(Command::class, $command);
        new CommandTester($command)->execute(['receivers' => ['sentry_test'], '--limit' => 1, '--time-limit' => 5]);
    }

    private function theOnlyEvent(): Event
    {
        $events = FakeSentryTransport::events();
        static::assertCount(1, $events);

        return $events[0];
    }

    /**
     * The arguments of the functions of the stack trace, which can hold a DID, a handle or a code of authorization.
     *
     * @return array<string, mixed>
     */
    private static function frameVariables(Event $event): array
    {
        $variables = [];

        foreach ($event->getExceptions() as $exception) {
            foreach ($exception->getStacktrace()?->getFrames() ?? [] as $frame) {
                $variables = [...$variables, ...$frame->getVars()];
            }
        }

        return $variables;
    }

    /**
     * @return list<string>
     */
    private static function exceptionTypes(Event $event): array
    {
        return array_values(array_map(
            static fn(ExceptionDataBag $exception): string => $exception->getType(),
            $event->getExceptions(),
        ));
    }

    private function signIn(string $handle, string $did): void
    {
        self::answer($this->client, self::submitHandle($this->client, $handle), $did);
    }
}
