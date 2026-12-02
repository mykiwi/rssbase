<?php

declare(strict_types=1);

namespace App\Subscription\Store;

use App\Subscription\Place;

/**
 * The store of each place.
 */
final readonly class Stores
{
    public function __construct(
        private RepositorySubscriptions $repository,
        private SpaceSubscriptions $space,
        private LocalSubscriptions $local,
    ) {}

    public function of(Place $place): SubscriptionStore
    {
        return match ($place) {
            Place::Repository => $this->repository,
            Place::Space => $this->space,
            Place::Local => $this->local,
        };
    }
}
