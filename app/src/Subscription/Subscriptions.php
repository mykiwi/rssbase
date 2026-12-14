<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Feed\Feed;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\Store\SessionPds;
use App\Subscription\Store\Stores;
use App\Subscription\Store\SubscriptionStore;
use Psr\Clock\ClockInterface;

/**
 * The subscriptions of an account, in the places where they live: its repository, its library when the session may
 * read it, and RssBase. A feed is followed once, whatever its visibility. A write goes to the account of the session.
 * When a write fails, the place is read again: a second device may have made the same change.
 */
final readonly class Subscriptions
{
    public function __construct(
        private Stores $stores,
        private SessionPds $session,
        private LibraryAccess $library,
        private VisibilityChange $visibility,
        private ClockInterface $clock,
    ) {}

    /**
     * The library is read only when the session may: otherwise its subscriptions are left out, and the places read say
     * so. Reading its own subscriptions, the account of the session deletes the public copies of its private ones, and
     * receives the copies that remain.
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     */
    public function of(Did $did): ReadSubscriptions
    {
        $subscriptions = [
            ...$this->stores->of(Place::Repository)->of($did),
            ...$this->stores->of(Place::Local)->of($did),
        ];
        $places = [Place::Repository, Place::Local];

        if (\in_array(Place::Space, $this->readablePlaces($did), strict: true)) {
            try {
                $subscriptions = [...$subscriptions, ...$this->stores->of(Place::Space)->of($did)];
                $places[] = Place::Space;
            } catch (SpaceRefused|WriteRefused) { // @mago-expect lint:no-empty-catch-clause
                // The provider no longer grants the library: the session reads what it may, and the index keeps the
                // feeds of the library.
            }
        }

        return new ReadSubscriptions(
            $this->visibility->repairAll($did, SubscriptionList::combined($subscriptions)),
            $places,
        );
    }

    /**
     * The places whose subscriptions the session reads: the library only when the account granted it to the session.
     *
     * @return non-empty-list<Place>
     */
    public function readablePlaces(Did $did): array
    {
        return $this->session->grantsLibraryOf($did) ? Place::cases() : [Place::Repository, Place::Local];
    }

    /**
     * @return ?Place where the subscription lives, or null when the account already follows the feed, under any of
     *                its addresses and in any place
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws PrivateUnavailable when the account may not keep a private subscription yet
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function subscribe(Feed $feed, Visibility $visibility): ?Place
    {
        $did = $this->session->did() ?? throw new WriteRefused('The session holds no tokens.');
        $key = $feed->address->recordKey();

        if (array_any($this->of($did)->subscriptions, static fn(Subscription $known): bool => $known->key() === $key)) {
            return null;
        }

        $place = Visibility::Private === $visibility ? $this->library->privatePlaceOf($did) : Place::Repository;
        $subscription = Subscription::follow($feed, $this->clock->now(), $place);

        try {
            $this->store($place)->add([$subscription]);
        } catch (ProviderUnreachable $exception) {
            return $this->store($place)->has($subscription->key()) ? null : throw $exception;
        }

        return $place;
    }

    /**
     * Deletes every copy of the subscription, in every place.
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function unsubscribe(Subscription $subscription): void
    {
        foreach (Place::cases() as $place) {
            $keys = $subscription->copies->keysIn($place);
            if ([] === $keys) {
                continue;
            }

            try {
                $this->store($place)->remove($keys);
            } catch (ProviderUnreachable $exception) {
                if (array_any($keys, fn(string $key): bool => $this->store($place)->has($key))) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * Writes the subscription again where it lived, with its first date: it comes back to its place in the list.
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function restore(Subscription $subscription): void
    {
        $place = $subscription->copies->place();

        try {
            $this->store($place)->add([$subscription->in($place)]);
        } catch (ProviderUnreachable $exception) {
            if (!$this->store($place)->has($subscription->key())) {
                throw $exception;
            }
        }
    }

    private function store(Place $place): SubscriptionStore
    {
        return $this->stores->of($place);
    }
}
