<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\AtProto\Identity\Did;
use App\Mercure\AccountListener;
use Psr\Log\LoggerInterface;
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

        foreach ($feedKeys as $feedKey) {
            $this->dispatch(new RefreshFeed($feedKey, $announceTo), new TransportNamesStamp(['feeds_now']));
        }
    }

    /**
     * The hourly readings stay out of the history of the dashboard of the workers: 24 rows per feed and per day.
     *
     * @param list<string> $feedKeys
     */
    public function hourly(array $feedKeys): void
    {
        foreach ($feedKeys as $feedKey) {
            $this->dispatch(new RefreshFeed($feedKey), new DisableMonitoringStamp());
        }
    }

    private function dispatch(RefreshFeed $refresh, TransportNamesStamp|DisableMonitoringStamp $stamp): void
    {
        try {
            $this->bus->dispatch($refresh, [$stamp]);
        } catch (MessengerException $exception) {
            $this->logger->warning('A reading of a feed did not start.', [
                'feed' => $refresh->feedKey,
                'exception' => $exception,
            ]);
        }
    }
}
