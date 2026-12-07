<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Did;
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
        return $this->change($from, static fn(
            Subscription $subscription,
            array $spellings,
        ): Categories => $subscription->categories->renamed($from, CategorySpellings::renamed($spellings, $from, $to)));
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
        return $this->change($name, static fn(
            Subscription $subscription,
            array $spellings,
        ): Categories => $subscription->categories->without($name));
    }

    /**
     * Adds categories to subscriptions, after those that they have, up to 10 for each.
     *
     * @param array<string, list<string>> $names the categories to add, by the key of the subscription
     *
     * @return int the subscriptions that did not take their categories
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws WriteRefused
     */
    public function add(array $names): int
    {
        $did = $this->session->did() ?? throw new WriteRefused('The session holds no tokens.');
        $subscriptions = $this->followed->of($did) ?? throw new ProviderUnreachable('The account does not answer.');
        $spellings = CategorySpellings::of($subscriptions);
        $concerned = array_values(array_filter($subscriptions, static fn(
            Subscription $subscription,
        ): bool => \array_key_exists($subscription->key(), $names)));

        return $this->writeAll(
            $did,
            $concerned,
            static fn(Subscription $subscription): Categories => $subscription->categories->with(array_map(
                static fn(string $name): string => CategorySpellings::spell($spellings, $name),
                $names[$subscription->key()] ?? [],
            )),
        );
    }

    /**
     * @param \Closure(Subscription, array<array-key, string>): Categories $change given the spelling of each category
     *                                                                     of the account (CategorySpellings)
     */
    private function change(string $name, \Closure $change): int
    {
        $did = $this->session->did() ?? throw new WriteRefused('The session holds no tokens.');
        $folded = CategoryName::fold($name);
        $subscriptions = $this->followed->of($did) ?? throw new ProviderUnreachable('The account does not answer.');
        $spellings = CategorySpellings::of($subscriptions);
        $concerned = array_values(array_filter($subscriptions, static fn(Subscription $subscription): bool => \in_array(
            $folded,
            $subscription->categories->folded(),
            strict: true,
        )));

        // The feeds of a place that the session may not read keep the category in the index.
        return (
            max(0, $this->index->countFeeds($did, $folded) - \count($concerned))
            + $this->writeAll($did, $concerned, static fn(Subscription $subscription): Categories => $change(
                $subscription,
                $spellings,
            ))
        );
    }

    /**
     * @param list<Subscription>                 $concerned
     * @param \Closure(Subscription): Categories $change
     *
     * @return int the subscriptions that were not written
     */
    private function writeAll(Did $did, array $concerned, \Closure $change): int
    {
        $left = 0;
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
     * @param list<Subscription>                 $subscriptions the subscriptions that live in this place
     * @param \Closure(Subscription): Categories $change
     *
     * @return int the subscriptions that were not written
     */
    private function write(array $subscriptions, Place $place, \Closure $change): int
    {
        $left = 0;
        $batch = [];
        foreach ($subscriptions as $subscription) {
            $categories = $change($subscription);
            if ($categories->names() === $subscription->categories->names()) {
                continue;
            }

            $edit = new Edit(
                $subscription->customTitle,
                $categories,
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
