<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Feed\Feed;
use App\Repository\AccountFeedRows;
use App\Subscription\Exception\OldAddressKept;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\Store\SessionPds;
use App\Subscription\Store\Stores;
use Psr\Clock\ClockInterface;

/**
 * Moves a subscription to the address of another feed. The key of a record derives from its address: the record of the
 * new address is written first, then the copies of the old one are deleted, so that a stop between the two leaves two
 * subscriptions rather than none. The index follows the new feed at once, and keeps the articles of the old one under
 * it (App\Entity\MovedFeed). A merge (SubscriptionMerge) ends the same way, once the subscription that the account had
 * at the new address is written.
 */
// The places of the records and the index, the time, and the metric of the suggestions.
// @mago-expect lint:excessive-parameter-list
final readonly class AddressChange
{
    public function __construct(
        private Stores $stores,
        private LibraryAccess $library,
        private SessionPds $session,
        private AccountFeedRows $rows,
        private ClockInterface $clock,
        private SuggestionUse $suggestions,
    ) {}

    /**
     * @return Place where the subscription lives now
     *
     * @throws AccountNotFound
     * @throws OldAddressKept     once the new address is followed, when the old record could not be deleted
     * @throws ProviderUnreachable
     * @throws PrivateUnavailable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function move(Subscription $subscription, Feed $feed, Edit $edit): Place
    {
        $did = $this->session->did() ?? throw new WriteRefused('The session holds no tokens.');
        $place = $subscription->copies->place();
        if ((Visibility::Private === $edit->visibility) !== $place->isPrivate()) {
            $place = Visibility::Private === $edit->visibility
                ? $this->library->privatePlaceOf($did)
                : Place::Repository;
        }

        $moved = new Subscription(
            $feed->address,
            $feed->title,
            $feed->siteUrl,
            $subscription->createdAt,
            Copies::one($place, $feed->address->recordKey()),
            $edit->customTitle,
            $edit->categories,
            Place::Repository === $place ? VisibilityChange::published($subscription)->extra : $subscription->extra,
        );
        $store = $this->stores->of($place);
        try {
            $store->add([$moved]);
        } catch (ProviderUnreachable $exception) {
            // The answer may be lost after the write: the record decides.
            if (!$store->has($moved->key())) {
                throw $exception;
            }
        }

        $this->suggestions->count($subscription, $moved->feed);
        $this->rows->moved($did, $subscription, $moved, $this->clock->now());
        $this->removeOld($subscription);

        return $place;
    }

    /**
     * The account follows $kept alone, which it followed already and which is written: the index keeps the articles of
     * the old feed under it, then the copies of the old subscription are deleted.
     *
     * @throws OldAddressKept once the subscriptions are merged, when the old record could not be deleted
     * @throws WriteRefused
     */
    public function merged(Subscription $old, Subscription $kept): void
    {
        $did = $this->session->did() ?? throw new WriteRefused('The session holds no tokens.');
        $this->suggestions->count($old, $kept->feed);
        $this->rows->merged($did, $old, $kept, $this->clock->now());
        $this->removeOld($old);
    }

    /**
     * @throws OldAddressKept
     */
    private function removeOld(Subscription $subscription): void
    {
        try {
            foreach (Place::cases() as $from) {
                $keys = $subscription->copies->keysIn($from);
                if ([] !== $keys) {
                    $this->stores->of($from)->remove($keys);
                }
            }
        } catch (AccountNotFound|ProviderUnreachable|SpaceRefused|WriteRefused $exception) {
            throw new OldAddressKept('The record of the old address stays.', previous: $exception);
        }
    }
}
