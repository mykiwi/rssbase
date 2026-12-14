<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\Store\Stores;
use App\Subscription\Store\SubscriptionStore;

/**
 * Writes the changes of the screen "Edit" in the account of the session. A change that keeps the place updates the
 * record where it lives. A change of visibility writes the new copy, then deletes the old one (VisibilityChange), and so
 * does a change of address (AddressChange).
 */
final readonly class SubscriptionEdit
{
    public function __construct(
        private Stores $stores,
        private VisibilityChange $visibility,
        private AddressChange $address,
    ) {}

    /**
     * @return Place where the subscription lives now
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws PrivateUnavailable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function apply(Subscription $subscription, Edit $edit): Place
    {
        if (null !== $edit->feed && $edit->feed->address->recordKey() !== $subscription->key()) {
            return $this->address->move($subscription, $edit->feed, $edit);
        }

        return $this->save($subscription, $edit->of($subscription), $edit->visibility);
    }

    /**
     * Writes the subscription as edited, with this visibility, where it lives or in its new place.
     *
     * @param Subscription $edited the subscription with its new title, categories and date, and its copies
     *
     * @return Place where the subscription lives now
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws PrivateUnavailable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function save(Subscription $subscription, Subscription $edited, Visibility $visibility): Place
    {
        $place = $subscription->copies->place();

        if ((Visibility::Private === $visibility) !== $place->isPrivate()) {
            if (Visibility::Private === $visibility) {
                return $this->visibility->makePrivate($edited);
            }

            $this->visibility->makePublic($edited);

            return Place::Repository;
        }

        if (!self::changes($subscription, $edited)) {
            return $place;
        }

        $this->rewrite($edited, $place);

        return $place;
    }

    private static function changes(Subscription $subscription, Subscription $edited): bool
    {
        return (
            $subscription->customTitle !== $edited->customTitle
            || $subscription->categories->names() !== $edited->categories->names()
            || 0 !== ($subscription->createdAt <=> $edited->createdAt)
        );
    }

    /**
     * Updates the record under the key of RssBase in its place, or writes it there when only another client wrote the
     * feed, under another key: the records under other keys are deleted then.
     */
    private function rewrite(Subscription $edited, Place $place): void
    {
        $store = $this->stores->of($place);
        $keys = $edited->copies->keysIn($place);

        self::write($store, $edited->in($place), $keys);
        $others = array_values(array_diff($keys, [$edited->key()]));
        if ([] !== $others) {
            $store->remove($others);
        }
    }

    /**
     * @param list<string> $keys the keys of the record in the place, as the account read them
     */
    private static function write(SubscriptionStore $store, Subscription $edited, array $keys): void
    {
        if (\in_array($edited->key(), $keys, strict: true) || $store->has($edited->key())) {
            $store->replace([$edited]);

            return;
        }

        $store->add([$edited]);
    }
}
