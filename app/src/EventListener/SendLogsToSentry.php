<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;

/**
 * Sends the entries of the logs that the SDK of Sentry keeps, after each message of the worker and each wait for one.
 * The bundle sends them at the end of a request or of a command, and messenger:consume runs for an hour in production:
 * until then, the entries would wait in memory, and a crash of the worker would lose them.
 */
final class SendLogsToSentry
{
    // After the listeners that stop the worker, which log the reason.
    #[AsEventListener(event: WorkerRunningEvent::class, priority: -1024)]
    public function __invoke(): void
    {
        \Sentry\logger()->flush();
    }
}
