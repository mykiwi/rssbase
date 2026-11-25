<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use Sentry\Event;
use Sentry\EventType;
use Sentry\Logs\Log;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;

/**
 * The transport of Sentry in the tests (config/packages/sentry.yaml): it keeps the events and the entries of the logs
 * instead of sending them. Its state is static, like the fake network, as the kernel restarts between the requests of
 * a test.
 */
final class FakeSentryTransport implements TransportInterface
{
    /** @var list<Event> */
    private static array $events = [];

    /** @var list<Log> */
    private static array $logs = [];

    /**
     * Also empties the buffer of the logs of the SDK, which is static: the entries of a test that never sent them
     * would arrive in the next test.
     */
    public static function reset(): void
    {
        \Sentry\logger()->flush();
        self::$events = [];
        self::$logs = [];
    }

    /**
     * @return list<Event> the events sent since the last reset, in order, without the logs
     */
    public static function events(): array
    {
        return self::$events;
    }

    /**
     * @return list<Log> the entries of the logs sent since the last reset, in order
     */
    public static function logs(): array
    {
        return self::$logs;
    }

    /**
     * @return list<string> the messages of the entries of the logs sent since the last reset, in order
     */
    public static function logMessages(): array
    {
        return array_map(static fn(Log $log): string => $log->getBody(), self::$logs);
    }

    #[\Override]
    public function send(Event $event): Result
    {
        $result = new Result(ResultStatus::success(), $event);

        if (EventType::logs() === $event->getType()) {
            array_push(self::$logs, ...array_values($event->getLogs()));

            return $result;
        }

        self::$events[] = $event;

        return $result;
    }

    #[\Override]
    public function close(?int $timeout = null): Result
    {
        return new Result(ResultStatus::success());
    }
}
