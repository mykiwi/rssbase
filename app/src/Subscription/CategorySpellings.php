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

    /**
     * @param list<Subscription> $subscriptions
     *
     * @return list<CategoryUse> the categories of these subscriptions, in alphabetical order
     */
    public static function used(array $subscriptions): array
    {
        $feeds = array_count_values(array_merge(...array_map(
            static fn(Subscription $subscription): array => $subscription->categories->folded(),
            $subscriptions,
        )));
        $used = [];
        foreach (self::of($subscriptions) as $folded => $name) {
            $used[] = new CategoryUse($name, $feeds[$folded] ?? 0);
        }

        return $used;
    }

    /**
     * The name that an account gives a category: a name that one of its categories has, whatever its case, takes
     * that spelling.
     *
     * @param array<array-key, string> $spellings as of() gives them
     */
    public static function spell(array $spellings, string $name): string
    {
        return $spellings[CategoryName::fold($name)] ?? $name;
    }

    /**
     * The new name of a renamed category: a new case of the same category stays as typed.
     *
     * @param array<array-key, string> $spellings as of() gives them
     */
    public static function renamed(array $spellings, string $from, string $to): string
    {
        return CategoryName::fold($to) === CategoryName::fold($from) ? $to : self::spell($spellings, $to);
    }
}
