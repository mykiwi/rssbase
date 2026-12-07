<?php

declare(strict_types=1);

namespace App\Subscription\Store;

use App\AtProto\Identity\Did;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Repo\Write;
use App\AtProto\Space\SpaceClient;
use App\Subscription\Library;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Subscription\SubscriptionList;
use App\Subscription\SubscriptionRecord;

/**
 * The private subscriptions in the library of the account, which only the account of the session reads and writes,
 * with its tokens.
 */
final readonly class SpaceSubscriptions implements SubscriptionStore
{
    public function __construct(
        private SpaceClient $spaces,
        private SessionPds $session,
    ) {}

    public function of(Did $did): array
    {
        $access = $this->session->access();
        if (!$access->tokens->did->equals($did)) {
            throw new WriteRefused('The library of another account is not readable.');
        }

        $records = $this->spaces->listRecords($access, Library::of($did), Subscription::COLLECTION);
        $this->session->keep($access);

        return SubscriptionList::of($records, Place::Space);
    }

    public function add(array $subscriptions): void
    {
        $this->write(array_map(static fn(Subscription $subscription): Write => Write::create(
            Subscription::COLLECTION,
            $subscription->key(),
            SubscriptionRecord::value($subscription),
        ), $subscriptions));
    }

    public function replace(array $subscriptions): void
    {
        $this->write(array_map(static fn(Subscription $subscription): Write => Write::update(
            Subscription::COLLECTION,
            $subscription->key(),
            SubscriptionRecord::value($subscription),
        ), $subscriptions));
    }

    public function remove(array $keys): void
    {
        $this->write(array_map(static fn(string $key): Write => Write::delete(Subscription::COLLECTION, $key), $keys));
    }

    public function has(string $key): bool
    {
        $access = $this->session->access();
        $has = $this->spaces->hasRecord($access, Library::of($access->tokens->did), Subscription::COLLECTION, $key);
        $this->session->keep($access);

        return $has;
    }

    /**
     * @param non-empty-list<Write> $writes
     */
    private function write(array $writes): void
    {
        $access = $this->session->access();
        $this->spaces->applyWrites($access, Library::of($access->tokens->did), $writes);
        $this->session->keep($access);
    }
}
