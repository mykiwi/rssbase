<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Feed\Feed;
use App\Repository\AccountFeedRows;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\Store\SessionPds;
use App\Subscription\Store\Stores;
use Psr\Clock\ClockInterface;

/**
 * Moves a subscription to the address of another feed. The key of a record derives from its address: the record of the
 * new address is written first, then the copies of the old one are deleted, so that a stop between the two leaves two
 * subscriptions rather than none. The index follows the new feed at once, and keeps the articles of the old one under
 * it (App\Entity\MovedFeed).
 */
final readonly class AddressChange
{
    public function __construct(
        private Stores $stores,
        private LibraryAccess $library,
        private SessionPds $session,
        private AccountFeedRows $rows,
        private ClockInterface $clock,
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
            $subscription->extra,
        );
        $this->stores->of($place)->add([$moved]);
        $this->rows->moved($did, $subscription, $moved, $this->clock->now());

        foreach (Place::cases() as $from) {
            $keys = $subscription->copies->keysIn($from);
            if ([] !== $keys) {
                $this->stores->of($from)->remove($keys);
            }
        }

        return $place;
    }
}
