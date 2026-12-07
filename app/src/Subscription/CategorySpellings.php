<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * The categories of an account, as its subscriptions name them: one spelling for each folded name, the one of its
 * oldest subscription (another client may have written another case).
 */
final class CategorySpellings
{
    /**
     * @param list<Subscription> $subscriptions
     *
     * @return array<array-key, string> the spelling of each category, by its folded name, in alphabetical order: a
     *                                   numeric name is an integer key
     */
    public static function of(array $subscriptions): array
    {
        usort($subscriptions, static fn(Subscription $a, Subscription $b): int => $a->createdAt <=> $b->createdAt);
        $spellings = [];
        foreach ($subscriptions as $subscription) {
            foreach ($subscription->categories->names() as $name) {
                $spellings[CategoryName::fold($name)] ??= $name;
            }
        }

        $collator = new \Collator('root');
        uasort($spellings, static fn(string $a, string $b): int => (int) $collator->compare($a, $b));

        return $spellings;
    }
}
