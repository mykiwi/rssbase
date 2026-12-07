<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\Entity\Feed;
use App\Feed\FailingFeed;
use App\Feed\Refresh\AwaitedReadings;
use App\Feed\Refresh\Readings;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountRepository;
use Psr\Clock\ClockInterface;

/**
 * The feeds that an account follows, read in its repository, its library and RssBase: RssBase keeps an index of
 * them, which the lists of articles join, and reads them while the account comes back. A feed that was never read, or not for a while, is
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
            $read = $this->subscriptions->of($did);
        } catch (AccountNotFound|ProviderUnreachable) {
            return null;
        }

        $this->index->follow($did, $read->subscriptions, $read->places, $now);
        $this->readings->now(
            $this->index->takeUnreadSince($did, $now->modify(\sprintf('-%d seconds', self::LATE)), $now, feedKey: null),
            $did,
        );

        return $read->subscriptions;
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
     * Reads at once the feeds of the account, the one of them or those of one of its categories (its folded name),
     * that were not read in the last minutes.
     */
    public function refresh(Did $did, ?string $feedKey = null, ?string $category = null): void
    {
        $now = $this->clock->now();
        $this->readings->now(
            $this->index->takeUnreadSince(
                $did,
                $now->modify(\sprintf('-%d seconds', Feed::RECENT)),
                $now,
                $feedKey,
                $category,
            ),
            $did,
        );
    }

    /**
     * The readings of the feeds of the account, or of the one of them, that its pages wait for, in the window of the
     * session (Readings::listening()).
     *
     * @return ?AwaitedReadings null once none is under way
     */
    public function awaitedReadings(Did $did, ?string $feedKey = null, ?string $category = null): ?AwaitedReadings
    {
        $listening = $this->readings->listening();
        if (null === $listening) {
            return null;
        }

        $readings = $this->index->readingProgress($did, $listening->openedAt, $this->clock->now(), $feedKey, $category);

        return 0 === $readings['waiting']
            ? null
            : new AwaitedReadings($readings['read'], $readings['waiting'], $listening);
    }

    /**
     * Whether the index of the account holds a feed: "Articles" invites an account without one to subscribe.
     */
    public function followsAFeed(Did $did): bool
    {
        return $this->index->hasFeeds($did);
    }
}
