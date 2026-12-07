<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\Store\Stores;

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

        $edited = $edit->of($subscription);
        $place = $subscription->copies->place();

        if ((Visibility::Private === $edit->visibility) !== $place->isPrivate()) {
            if (Visibility::Private === $edit->visibility) {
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
        );
    }

    /**
     * Updates the record in its place. A record that another client wrote under another key is written again under the
     * key of RssBase, then deleted.
     */
    private function rewrite(Subscription $edited, Place $place): void
    {
        $store = $this->stores->of($place);
        $keys = $edited->copies->keysIn($place);

        if ([$edited->key()] === $keys) {
            $store->replace([$edited->in($place)]);

            return;
        }

        if (!$store->has($edited->key())) {
            $store->add([$edited->in($place)]);
        }

        $others = array_values(array_diff($keys, [$edited->key()]));
        if ([] !== $others) {
            $store->remove($others);
        }
    }
}
