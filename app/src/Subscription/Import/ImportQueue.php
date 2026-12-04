<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\AtProto\Identity\Did;
use App\Repository\OpmlImportLineRepository;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;
use Symfony\Component\Messenger\Stamp\StampInterface;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Zenstruck\Messenger\Monitor\Stamp\DisableMonitoringStamp;

/**
 * Sends the lines of an import to the worker. The messages stay out of the history of the dashboard of the workers:
 * one row per feed. A line whose message was lost goes again from the page of the import, once the queue of the imports
 * holds no message: imports comes last, and a line often waits there behind others.
 */
final readonly class ImportQueue
{
    /**
     * The lines of an import that wait in the queue at once: the next one goes when the worker opened one, and the
     * imports of several accounts take turns.
     */
    public const int IN_FLIGHT = 10;

    /**
     * Seconds without a line sent after which the lines of an import that wait go again, when the queue is empty: a
     * line that the worker opens takes 15 seconds at most.
     */
    private const int LOST_AFTER = 60;

    public function __construct(
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
        private OpmlImportLineRepository $lines,
        private ClockInterface $clock,
        #[Autowire(service: 'messenger.transport.imports')]
        private TransportInterface $transport,
    ) {}

    /**
     * @param list<int> $lines
     */
    public function send(array $lines, Did $account): void
    {
        $this->dispatch($lines, $account);
    }

    /**
     * Sends again the lines of the running import of the account that the worker should have opened by now.
     */
    public function sendAgain(Did $account): void
    {
        // The transport of the tests handles the messages at once, and keeps none.
        if ($this->transport instanceof MessageCountAwareInterface && $this->transport->getMessageCount() > 0) {
            return;
        }

        $now = $this->clock->now();
        $before = $now->modify(\sprintf('-%d seconds', self::LOST_AFTER));
        $this->send($this->lines->takeLost($account, $before, $now, self::IN_FLIGHT), $account);
    }

    /**
     * Sends the next line of the running import of the account, once the worker opened one.
     */
    public function sendNext(Did $account): void
    {
        // After the message that the worker handles: in a synchronous bus, as in the tests, each line would otherwise
        // open the next one inside it, as deep as the import is long.
        $this->dispatch(
            $this->lines->takeNext($account, $this->clock->now(), count: 1),
            $account,
            new DispatchAfterCurrentBusStamp(),
        );
    }

    /**
     * @param list<int> $lines
     */
    private function dispatch(array $lines, Did $account, StampInterface ...$stamps): void
    {
        foreach ($lines as $line) {
            try {
                $this->bus->dispatch(new OpenImportLine($line, $account), [new DisableMonitoringStamp(), ...$stamps]);
            } catch (MessengerException $exception) {
                $this->logger->warning('A feed of an import did not go to the worker.', [
                    'line' => $line,
                    'exception' => $exception,
                ]);
            }
        }
    }
}
