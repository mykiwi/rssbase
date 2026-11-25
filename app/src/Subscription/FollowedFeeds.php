<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\Entity\Feed;
use App\Feed\FailingFeed;
use App\Feed\Refresh\Readings;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountRepository;
use Psr\Clock\ClockInterface;

/**
 * The feeds that an account follows, read in its repository: RssBase keeps an index of them, which the lists of
 * articles join, and reads them while the account comes back. A feed that was never read, or not for a while, is
 * read at once, and the account hears when the reading ends.
 */
final readonly class FollowedFeeds
{
    /**
     * Seconds without a reading after which a feed is late: its readers came back after the 30 days without one.
     */
    private const int LATE = 7200;

    public function __construct(
        private Subscriptions $subscriptions,
        private AccountFeedRepository $index,
        private AccountRepository $accounts,
        private Readings $readings,
        private ClockInterface $clock,
    ) {}

    /**
     * @return ?list<Subscription> the subscriptions of the account, or null when its PDS does not answer: the index
     *                             then stays as the last visit left it
     */
    public function of(Did $did): ?array
    {
        $now = $this->clock->now();
        $this->accounts->recordVisit($did, $now);

        try {
            $subscriptions = $this->subscriptions->of($did);
        } catch (AccountNotFound|ProviderUnreachable) {
            return null;
        }

        $this->index->follow($did, $subscriptions, $now);
        $this->readings->now(
            $this->index->findUnreadSince($did, $now->modify(\sprintf('-%d seconds', self::LATE))),
            $did,
        );

        return $subscriptions;
    }

    /**
     * The feeds of the account whose last reading failed, as the last call to of() left its index.
     *
     * @return array<string, FailingFeed> by the key of the feed
     */
    public function failing(Did $did): array
    {
        return $this->index->findFailingFor($did);
    }

    /**
     * @return ?FollowedFeed null when the account does not follow the feed, as the last call to of() left its index
     */
    public function find(Did $did, string $feedKey): ?FollowedFeed
    {
        return $this->index->findFollowed($did, $feedKey);
    }

    /**
     * Reads at once the feeds of the account, or the one of them, that were not read in the last minutes.
     */
    public function refresh(Did $did, ?string $feedKey = null): void
    {
        $this->readings->now($this->unreadSince($did, $this->clock->now(), $feedKey), $did);
    }

    /**
     * Whether readings that the account asked for since this date have not ended: a feed that was due then and that
     * no reading has reached since.
     */
    public function waitsForReadings(Did $did, \DateTimeImmutable $askedAt, ?string $feedKey = null): bool
    {
        return [] !== $this->unreadSince($did, $askedAt, $feedKey);
    }

    /**
     * @return list<string> the keys of the feeds not read in the minutes before this date
     */
    private function unreadSince(Did $did, \DateTimeImmutable $date, ?string $feedKey): array
    {
        return $this->index->findUnreadSince($did, $date->modify(\sprintf('-%d seconds', Feed::RECENT)), $feedKey);
    }
}
