<?php

declare(strict_types=1);

namespace App\Subscription\Suggestion;

use App\Article\ArticleTarget;
use App\Subscription\CategoryName;

/**
 * A category that the screen "Edit" suggests for a feed.
 */
final readonly class SuggestedCategory
{
    /**
     * The suggestions that a page shows at most.
     */
    public const int SHOWN = 3;

    /**
     * @param bool $isNew whether no subscription of the reader has this category
     */
    private function __construct(
        public string $name,
        public bool $isNew,
    ) {}

    /**
     * What a page shows of the names that the model gave, compared with the categories of the reader as they are now:
     * those that the subscription has are left out, and a name that the reader uses takes the spelling of the reader,
     * whatever the model said of it. New names show only when no category of the reader suits the feed. "aggregator",
     * which changes how a feed reads, is never a new name.
     *
     * @param list<string>             $names
     * @param array<array-key, string> $own   the categories of the reader, private ones too, by folded name
     * @param list<string>             $set   the folded names of the categories of the subscription
     *
     * @return list<self>
     */
    public static function among(array $names, array $own, array $set): array
    {
        $folded = array_map(CategoryName::fold(...), $names);
        $suiting = array_filter($folded, static fn(string $name): bool => \array_key_exists($name, $own));
        $shown = [] === $suiting
            ? array_map(
                static fn(string $name): self => new self($name, isNew: true),
                array_filter(
                    $names,
                    static fn(string $name): bool => ArticleTarget::CATEGORY !== CategoryName::fold($name),
                ),
            )
            : array_map(
                static fn(string $name): self => new self($own[$name], isNew: false),
                array_diff($suiting, $set),
            );

        return \array_slice(array_values($shown), offset: 0, length: self::SHOWN);
    }
}
