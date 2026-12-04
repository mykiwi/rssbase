<?php

declare(strict_types=1);

namespace App\EventListener;

use Sentry\State\HubInterface;
use Sentry\Tracing\SpanStatus;
use Sentry\Tracing\TransactionContext;
use Sentry\Tracing\TransactionSource;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;

/**
 * A transaction of Sentry for each message of the worker, named after its class, with the spans of the queries and of
 * the HTTP requests it makes. The bundle traces the requests and the commands, not messenger:consume, which runs for an
 * hour. The listener runs inside the scope that the bundle opens for each message (isolate_context_by_message in
 * config/packages/sentry.yaml), whose listeners take the priority 50: it starts after the scope opens, and ends
 * before the scope sends what it holds.
 */
final readonly class TraceWorkerMessages
{
    public function __construct(
        private HubInterface $hub,
    ) {}

    #[AsEventListener(priority: 0)]
    public function start(WorkerMessageReceivedEvent $event): void
    {
        $transaction = $this->hub->startTransaction(TransactionContext::make()
            ->setOp('queue.process')
            ->setName($event->getEnvelope()->getMessage()::class)
            ->setSource(TransactionSource::task())
            ->setData(['messaging.destination.name' => $event->getReceiverName()]));
        $this->hub->setSpan($transaction);
    }

    #[AsEventListener(priority: 100)]
    public function handled(WorkerMessageHandledEvent $event): void
    {
        $this->finish(SpanStatus::ok());
    }

    #[AsEventListener(priority: 100)]
    public function failed(WorkerMessageFailedEvent $event): void
    {
        $this->finish(SpanStatus::internalError());
    }

    /**
     * The transaction stays the span of the scope, so that the event of a failure, which the bundle captures next,
     * carries its trace.
     */
    private function finish(SpanStatus $status): void
    {
        $transaction = $this->hub->getTransaction();
        $transaction?->setStatus($status);
        $transaction?->finish();
    }
}
