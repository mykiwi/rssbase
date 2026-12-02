<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * The subscriptions of an account, and the places that were read: a place that was not read may hold more.
 */
final readonly class ReadSubscriptions
{
    /**
     * @param list<Subscription>    $subscriptions
     * @param non-empty-list<Place> $places
     */
    public function __construct(
        public array $subscriptions,
        public array $places,
    ) {}
}
