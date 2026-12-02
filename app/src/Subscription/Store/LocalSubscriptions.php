<?php

declare(strict_types=1);

namespace App\Subscription\Store;

use App\AtProto\Identity\Did;
use App\AtProto\Repo\Exception\WriteRefused;
use App\Repository\PrivateSubscriptionRepository;
use App\Subscription\Place;
use Doctrine\DBAL\Connection;

/**
 * The private subscriptions that RssBase keeps for an account whose provider does not serve spaces yet.
 */
final readonly class LocalSubscriptions implements SubscriptionStore
{
    public function __construct(
        private PrivateSubscriptionRepository $repository,
        private SessionPds $session,
        private Connection $connection,
    ) {}

    public function place(): Place
    {
        return Place::Local;
    }

    public function of(Did $did): array
    {
        return $this->repository->findOf($did);
    }

    public function add(array $subscriptions): void
    {
        $did = $this->did();
        $this->connection->transactional(function () use ($did, $subscriptions): void {
            foreach ($subscriptions as $subscription) {
                if (!$this->repository->add($did, $subscription)) {
                    throw new \RuntimeException(\sprintf('The account already keeps "%s".', $subscription->key()));
                }
            }
        });
    }

    public function remove(array $keys): void
    {
        $this->repository->remove($this->did(), $keys);
    }

    public function has(string $key): bool
    {
        return $this->repository->has($this->did(), $key);
    }

    private function did(): Did
    {
        return $this->session->did() ?? throw new WriteRefused('The session holds no tokens.');
    }
}
