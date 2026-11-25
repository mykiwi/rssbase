<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use Sentry\Event;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;

/**
 * The transport of Sentry in the tests (config/packages/sentry.yaml): it keeps the events instead of sending them.
 * Its state is static, like the fake network, as the kernel restarts between the requests of a test.
 */
final class FakeSentryTransport implements TransportInterface
{
    /** @var list<Event> */
    private static array $events = [];

    public static function reset(): void
    {
        self::$events = [];
    }

    /**
     * @return list<Event> the events sent since the last reset, in order
     */
    public static function events(): array
    {
        return self::$events;
    }

    #[\Override]
    public function send(Event $event): Result
    {
        self::$events[] = $event;

        return new Result(ResultStatus::success(), $event);
    }

    #[\Override]
    public function close(?int $timeout = null): Result
    {
        return new Result(ResultStatus::success());
    }
}
