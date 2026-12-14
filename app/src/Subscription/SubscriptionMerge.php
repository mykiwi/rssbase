<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Subscription\Exception\OldAddressKept;
use App\Subscription\Exception\PrivateUnavailable;

/**
 * Merges a subscription into the one that the account has at its new address, on the screen "Edit". The subscription
 * that remains takes the title, the categories and the visibility of the form, and the oldest date of the two. It is
 * written first, then the index keeps the articles of the old feed under it (App\Entity\MovedFeed), then the copies of
 * the old subscription are deleted: a stop between two writes leaves two subscriptions rather than none.
 */
final readonly class SubscriptionMerge
{
    public function __construct(
        private SubscriptionEdit $edits,
        private AddressChange $address,
    ) {}

    /**
     * @param Edit $edit the changes of the form, merged into the subscription that the account has at the new address
     *
     * @return Place where the subscription that remains lives now
     *
     * @throws AccountNotFound
     * @throws OldAddressKept     once the subscriptions are merged, when the old record could not be deleted
     * @throws ProviderUnreachable
     * @throws PrivateUnavailable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function merge(Subscription $old, Edit $edit): Place
    {
        $kept = $edit->into ?? throw new \LogicException('The edit merges into no subscription.');
        $merged = new Subscription(
            $kept->feed,
            $kept->title,
            $kept->siteUrl,
            min($old->createdAt, $kept->createdAt),
            $kept->copies,
            $edit->customTitle,
            $edit->categories,
            $kept->extra,
        );

        $place = $this->edits->save($kept, $merged, $edit->visibility);
        $this->address->merged($old, $merged->in($place));

        return $place;
    }
}
