<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Repo\RepoClient;
use App\AtProto\Repo\Write;
use App\Feed\Feed;
use App\Security\AuthorizationFlow;
use App\Security\PdsNonce;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The subscriptions of an account, read and written in its repository. A write goes to the account of the session,
 * with its tokens. When a write fails, the repository is read again: a second device may have made the same change.
 */
final readonly class Subscriptions
{
    public function __construct(
        private RepoClient $repo,
        private AccountPds $accountPds,
        private AuthorizationFlow $flow,
        private RequestStack $requests,
    ) {}

    /**
     * @return list<Subscription>
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     */
    public function of(Did $did): array
    {
        return SubscriptionList::of($this->repo->listRecords(
            $this->accountPds->of($did),
            $did,
            Subscription::COLLECTION,
        ));
    }

    /**
     * @return bool false when the account already follows the feed, under any of its addresses
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws WriteRefused
     */
    public function subscribe(Feed $feed): bool
    {
        $subscription = Subscription::follow($feed, new \DateTimeImmutable());
        $did = $this->did();
        $followed = array_any(
            $this->of($did),
            static fn(Subscription $known): bool => $known->key() === $subscription->key(),
        );

        if ($followed) {
            return false;
        }

        try {
            $this->write([Write::create(Subscription::COLLECTION, $subscription->key(), $subscription->record())]);
        } catch (ProviderUnreachable $exception) {
            return $this->exists($did, $subscription->key()) ? false : throw $exception;
        }

        return true;
    }

    /**
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws WriteRefused
     */
    public function unsubscribe(Subscription $subscription): void
    {
        try {
            $this->write(array_map(static fn(string $key): Write => Write::delete(
                Subscription::COLLECTION,
                $key,
            ), $subscription->recordKeys));
        } catch (ProviderUnreachable $exception) {
            $did = $this->did();
            if (array_any($subscription->recordKeys, fn(string $key): bool => $this->exists($did, $key))) {
                throw $exception;
            }
        }
    }

    /**
     * Writes the subscription again, with its first date: it comes back to its place in the list.
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws WriteRefused
     */
    public function restore(Subscription $subscription): void
    {
        try {
            $this->write([Write::create(Subscription::COLLECTION, $subscription->key(), $subscription->record())]);
        } catch (ProviderUnreachable $exception) {
            if (!$this->exists($this->did(), $subscription->key())) {
                throw $exception;
            }
        }
    }

    /**
     * @param non-empty-list<Write> $writes
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws WriteRefused
     */
    private function write(array $writes): void
    {
        $session = $this->requests->getSession();
        $tokens = $this->flow->tokens($session) ?? throw new WriteRefused('The session holds no tokens.');
        $pds = $this->accountPds->of($tokens->did);

        PdsNonce::keep($session, $this->repo->applyWrites($pds, $tokens, $writes, PdsNonce::of($session)));
    }

    /**
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     */
    private function exists(Did $did, string $key): bool
    {
        return null !== $this->repo->getRecord($this->accountPds->of($did), $did, Subscription::COLLECTION, $key);
    }

    /**
     * @throws WriteRefused
     */
    private function did(): Did
    {
        return (
            $this->flow->tokens($this->requests->getSession())->did ?? throw new WriteRefused(
                'The session holds no tokens.',
            )
        );
    }
}
