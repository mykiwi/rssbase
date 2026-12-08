<?php

declare(strict_types=1);

namespace App\Subscription\Store;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Identity\Pds;
use App\AtProto\Repo\RepoClient;
use App\AtProto\Repo\Write;
use App\Subscription\AccountPds;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Subscription\SubscriptionList;
use App\Subscription\SubscriptionRecord;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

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
        #[Autowire(service: 'cache.repository_subscriptions')]
        private CacheItemPoolInterface $cache,
    ) {}

    public function of(Did $did): array
    {
        $pds = $this->accountPds->of($did);

        try {
            return $this->read($pds, $did);
        } catch (ProviderUnreachable $exception) {
            $current = $this->accountPds->refresh($did);
            if ($current->value === $pds->value) {
                throw $exception;
            }

            return $this->read($current, $did);
        }
    }

    /**
     * Each render of "Articles" and "Subscriptions" reads the subscriptions, and a PDS lists them 100 at a time, one
     * request after the other. The subscriptions are kept with the revision of the repository: while the revision
     * stays, so do the records. The revision is read before the records, so that kept records are never older than
     * their revision.
     *
     * @return list<Subscription>
     *
     * @throws ProviderUnreachable
     */
    private function read(Pds $pds, Did $did): array
    {
        $revision = $this->repo->revision($pds, $did);
        $item = $this->cache->getItem(hash('sha256', $did->value));
        /** @var mixed $kept */
        $kept = $item->get();

        if (null !== $revision && $item->isHit() && \is_array($kept) && $revision === ($kept['revision'] ?? null)) {
            /** @var list<Subscription> */
            return $kept['subscriptions'];
        }

        $subscriptions = SubscriptionList::of(
            $this->repo->listRecords($pds, $did, Subscription::COLLECTION),
            Place::Repository,
        );

        if (null !== $revision) {
            $this->cache->save($item->set(['revision' => $revision, 'subscriptions' => $subscriptions]));
        }

        return $subscriptions;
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
