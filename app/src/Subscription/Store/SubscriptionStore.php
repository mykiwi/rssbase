<?php

declare(strict_types=1);

namespace App\Subscription\Store;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Subscription\Subscription;

/**
 * One place where the subscriptions of an account live. A write goes to the account of the session.
 */
interface SubscriptionStore
{
    /**
     * @return list<Subscription> each with its copy in this place only
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws SpaceRefused
     */
    public function of(Did $did): array;

    /**
     * Writes the subscriptions in one batch, all of them or none. A key that a PDS holds already fails the batch, and the
     * caller asks has() what the place holds.
     *
     * @param non-empty-list<Subscription> $subscriptions
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function add(array $subscriptions): void;

    /**
     * Writes the subscriptions again under their keys, in one batch, all of them or none: a key that the place does not
     * hold fails the batch.
     *
     * @param non-empty-list<Subscription> $subscriptions
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function replace(array $subscriptions): void;

    /**
     * @param non-empty-list<string> $keys
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function remove(array $keys): void;

    /**
     * Whether the account of the session holds this key here, after a write whose answer did not come.
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function has(string $key): bool;
}
