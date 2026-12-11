<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\AtProto\Identity\Did;
use App\Entity\Feed;
use App\Mercure\AccountHub;
use App\Repository\FeedRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Readings of feeds, once for all of their readers, several at once (FeedReader::readEach): each one is written as
 * soon as it ends. A feed read in the last minutes is not read again: the readers who ask for it see what that
 * reading found.
 */
#[AsMessageHandler]
final readonly class RefreshFeedsHandler
{
    public function __construct(
        private FeedRepository $feeds,
        private FeedReader $reader,
        private ReadingResult $result,
        private AccountHub $accounts,
        private ClockInterface $clock,
    ) {}

    public function __invoke(RefreshFeeds $refresh): void
    {
        $now = $this->clock->now();
        $due = array_values(array_filter(
            $this->feeds->findBy(['recordKey' => $refresh->feedKeys]),
            static fn(Feed $feed): bool => !$feed->wasReadRecently($now),
        ));

        $dueKeys = array_map(static fn(Feed $feed): string => $feed->getRecordKey(), $due);
        foreach (array_diff($refresh->feedKeys, $dueKeys) as $feedKey) {
            $this->ended($feedKey, $refresh->announceTo);
        }

        $ended = [];
        $read = [];
        try {
            foreach ($this->reader->readEach($due) as $feed => $reading) {
                $this->result->apply($feed, $reading, $now);
                $this->feeds->save($feed);
                $read[] = $feed;
                $ended[] = $feed->getRecordKey();
                $this->ended($feed->getRecordKey(), $refresh->announceTo);
            }

            foreach ($read as $feed) {
                $this->result->catchUp($feed);
                $this->feeds->save($feed);
            }
        } finally {
            // A reading that is not written fails the message: its pages stop waiting for the others too, which the
            // next hourly readings take.
            foreach (array_diff($dueKeys, $ended) as $feedKey) {
                $this->ended($feedKey, $refresh->announceTo);
            }
        }
    }

    private function ended(string $feedKey, ?Did $announceTo): void
    {
        $this->feeds->endReading($feedKey);

        if (null !== $announceTo) {
            $this->accounts->announce($announceTo);
        }
    }
}
