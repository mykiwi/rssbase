<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\Repository\AccountFeedRows;
use App\Subscription\Subscription;
use App\Subscription\Subscriptions;

/**
 * The feeds that an account follows, for an import that must not follow them again: those of its places, and those
 * of its index. A session without the access to the library does not read it, but the index keeps its feeds: without
 * them, a feed followed in private would come back as new, preselected public, and its address would be published.
 */
final readonly class FollowedKeys
{
    public function __construct(
        private Subscriptions $subscriptions,
        private AccountFeedRows $index,
    ) {}

    /**
     * @return array<string, true> by the key of the feed
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     */
    public function of(Did $did): array
    {
        $keys = array_map(
            static fn(Subscription $subscription): string => $subscription->key(),
            $this->subscriptions->of($did)->subscriptions,
        );

        return array_fill_keys([...$keys, ...$this->index->keysOf($did)], value: true);
    }
}
