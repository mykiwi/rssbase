<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;

/**
 * Sends the entries of the logs that the worker writes outside of a message, such as a warning of its transport, after
 * each message and each wait for one. The bundle sends the entries of a message when the message ends
 * (isolate_context_by_message in config/packages/sentry.yaml), and the others at the end of the command only:
 * messenger:consume runs for an hour in production, and a crash of the worker would lose them.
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
