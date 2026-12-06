<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\AtProto\Identity\Did;
use App\Mercure\AccountListener;
use App\Mercure\Listening;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
use Zenstruck\Messenger\Monitor\Stamp\DisableMonitoringStamp;

/**
 * Asks the worker to read feeds. A page that asks never fails with it: a reading that does not start leaves the feed
 * to its next hourly reading.
 */
final readonly class Readings
{
    public function __construct(
        private MessageBusInterface $bus,
        private AccountListener $listener,
        private LoggerInterface $logger,
        #[Autowire(service: 'doctrine.dbal.workers_connection')]
        private Connection $queues,
    ) {}

    /**
     * Readings that a reader waits for, before the hourly ones. The account hears when each one ends, and its page
     * listens for them.
     *
     * @param list<string> $feedKeys
     */
    public function now(array $feedKeys, Did $announceTo): void
    {
        if ([] !== $feedKeys) {
            $this->listener->open();
        }

        $this->dispatch(
            array_map(static fn(string $feedKey): RefreshFeed => new RefreshFeed($feedKey, $announceTo), $feedKeys),
            new TransportNamesStamp(['feeds_now']),
        );
    }

    /**
     * The window in which the pages of the session listen for the end of the readings that they asked for.
     */
    public function listening(): ?Listening
    {
        return $this->listener->current();
    }

    /**
     * The hourly readings stay out of the history of the dashboard of the workers: 24 rows per feed and per day.
     *
     * @param list<string> $feedKeys
     */
    public function hourly(array $feedKeys): void
    {
        $this->dispatch(
            array_map(static fn(string $feedKey): RefreshFeed => new RefreshFeed($feedKey), $feedKeys),
            new DisableMonitoringStamp(),
        );
    }

    /**
     * The queues are in the SQLite database of the workers, where each message alone is a transaction that waits for
     * the disk: 600 messages take 12 s one by one, and 0.3 s in one transaction. A message that fails leaves the others.
     *
     * @param list<RefreshFeed> $refreshes
     */
    private function dispatch(array $refreshes, TransportNamesStamp|DisableMonitoringStamp $stamp): void
    {
        if ([] === $refreshes) {
            return;
        }

        $this->queues->transactional(function () use ($refreshes, $stamp): void {
            foreach ($refreshes as $refresh) {
                try {
                    $this->bus->dispatch($refresh, [$stamp]);
                } catch (MessengerException $exception) {
                    $this->logger->warning('A reading of a feed did not start.', [
                        'feed' => $refresh->feedKey,
                        'exception' => $exception,
                    ]);
                }
            }
        });
    }
}
