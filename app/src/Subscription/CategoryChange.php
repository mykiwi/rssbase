<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Repository\AccountFeedCategoryRepository;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\Store\SessionPds;
use App\Subscription\Store\Stores;

/**
 * Renames or deletes a category in every subscription of the account of the session that has it: a batch of 200
 * records at most for each place, and one write for a record that another client wrote under another key. A batch
 * that fails, or a place that the session may not read, leaves its subscriptions as they were: doing the change again
 * writes only those. Each read of the subscriptions brings the index up to date (FollowedFeeds).
 */
final readonly class CategoryChange
{
    private const int BATCH = 200;

    public function __construct(
        private FollowedFeeds $followed,
        private Stores $stores,
        private SessionPds $session,
        private SubscriptionEdit $edits,
        private AccountFeedCategoryRepository $index,
    ) {}

    /**
     * The category $from becomes $to: where $to is already there, the two make one.
     *
     * @return int the subscriptions that still have $from
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws WriteRefused
     */
    public function rename(string $from, string $to): int
    {
        return $this->change($from, static fn(Categories $categories): Categories => $categories->renamed($from, $to));
    }

    /**
     * @return int the subscriptions that still have the category
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws WriteRefused
     */
    public function delete(string $name): int
    {
        return $this->change($name, static fn(Categories $categories): Categories => $categories->without($name));
    }

    /**
     * @param \Closure(Categories): Categories $change
     */
    private function change(string $name, \Closure $change): int
    {
        $did = $this->session->did() ?? throw new WriteRefused('The session holds no tokens.');
        $folded = CategoryName::fold($name);
        $concerned = array_values(array_filter(
            $this->followed->of($did) ?? throw new ProviderUnreachable('The account does not answer.'),
            static fn(Subscription $subscription): bool => \in_array(
                $folded,
                $subscription->categories->folded(),
                strict: true,
            ),
        ));
        // The feeds of a place that the session may not read keep the category in the index.
        $left = max(0, $this->index->countFeeds($did, $folded) - \count($concerned));

        foreach (Place::cases() as $place) {
            $left += $this->write(
                array_values(array_filter(
                    $concerned,
                    static fn(Subscription $subscription): bool => $subscription->copies->place() === $place,
                )),
                $place,
                $change,
            );
        }

        // The index follows the subscriptions as they are now.
        $this->followed->of($did);

        return $left;
    }

    /**
     * @param list<Subscription>               $subscriptions the subscriptions that live in this place
     * @param \Closure(Categories): Categories $change
     *
     * @return int the subscriptions that were not written
     */
    private function write(array $subscriptions, Place $place, \Closure $change): int
    {
        $left = 0;
        $batch = [];
        foreach ($subscriptions as $subscription) {
            $edit = new Edit(
                $subscription->customTitle,
                $change($subscription->categories),
                $place->isPrivate() ? Visibility::Private : Visibility::Public,
            );
            if ([$subscription->key()] === $subscription->copies->keysIn($place)) {
                $batch[] = $edit->of($subscription)->in($place);
                continue;
            }

            try {
                $this->edits->apply($subscription, $edit);
            } catch (AccountNotFound|PrivateUnavailable|ProviderUnreachable|SpaceRefused|WriteRefused) {
                ++$left;
            }
        }

        foreach (array_chunk($batch, self::BATCH) as $chunk) {
            try {
                $this->stores->of($place)->replace($chunk);
            } catch (AccountNotFound|ProviderUnreachable|SpaceRefused|WriteRefused) {
                $left += \count($chunk);
            }
        }

        return $left;
    }
}
