<?php

declare(strict_types=1);

namespace App\Subscription\Store;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\RepoClient;
use App\AtProto\Repo\Write;
use App\Subscription\AccountPds;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Subscription\SubscriptionList;
use App\Subscription\SubscriptionRecord;

/**
 * The public subscriptions, in the repository of the account: anyone reads them, the account of the session writes
 * them.
 */
final readonly class RepositorySubscriptions implements SubscriptionStore
{
    public function __construct(
        private RepoClient $repo,
        private AccountPds $accountPds,
        private SessionPds $session,
    ) {}

    public function of(Did $did): array
    {
        $pds = $this->accountPds->of($did);

        try {
            $records = $this->repo->listRecords($pds, $did, Subscription::COLLECTION);
        } catch (ProviderUnreachable $exception) {
            $current = $this->accountPds->refresh($did);
            if ($current->value === $pds->value) {
                throw $exception;
            }

            $records = $this->repo->listRecords($current, $did, Subscription::COLLECTION);
        }

        return SubscriptionList::of($records, Place::Repository);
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

        return null !== $this->repo->getRecord($access->pds, $access->tokens->did, Subscription::COLLECTION, $key);
    }

    /**
     * @param non-empty-list<Write> $writes
     */
    private function write(array $writes): void
    {
        $access = $this->session->access();
        $this->repo->applyWrites($access, $writes);
        $this->session->keep($access);
    }
}
