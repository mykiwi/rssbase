<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * The categories of a subscription, the "tags" of its record: 10 names at most (App\Subscription\CategoryName). Two
 * names with the same folded form are one category, which keeps the first spelling. The names are kept in the order
 * of their folded forms, so that writing a record again without a change writes the same value.
 *
 * @see ../../../lexicons/README.md
 */
final readonly class Categories
{
    public const int MAX = 10;

    /**
     * @param array<string, string> $names the names by their folded form, in the order of the folded forms
     */
    private function __construct(
        private array $names,
    ) {}

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * The categories of a record or of a form: the names that are not valid are left out, and the names after the
     * 10th.
     *
     * @param iterable<string> $names
     */
    public static function of(iterable $names): self
    {
        $kept = [];

        foreach ($names as $typed) {
            $name = CategoryName::of($typed);

            if (null === $name || CategoryName::isTooLong($name)) {
                continue;
            }

            $kept[CategoryName::fold($name)] ??= $name;

            if (\count($kept) === self::MAX) {
                break;
            }
        }

        return self::sorted($kept);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_values($this->names);
    }

    /**
     * @return list<string>
     */
    public function folded(): array
    {
        return array_map(strval(...), array_keys($this->names));
    }

    /**
     * The categories where the category $from is $to: when $to is already there, the two make one, with the spelling
     * of $to.
     */
    public function renamed(string $from, string $to): self
    {
        $folded = CategoryName::fold($from);

        if (!\array_key_exists($folded, $this->names)) {
            return $this;
        }

        $names = $this->names;
        unset($names[$folded]);
        $names[CategoryName::fold($to)] = $to;

        return self::sorted($names);
    }

    public function without(string $name): self
    {
        $names = $this->names;
        unset($names[CategoryName::fold($name)]);

        return new self($names);
    }

    /**
     * @return list<string> the names of these categories, then those of the other that these lack, all of them: a form
     *                      refuses more than MAX
     */
    public function union(self $other): array
    {
        return [...$this->names(), ...array_values(array_diff_key($other->names, $this->names))];
    }

    /**
     * These categories and the new names, up to 10: the names that do not fit are left out.
     *
     * @param list<string> $names
     */
    public function with(array $names): self
    {
        return self::of([...$this->names(), ...$names]);
    }

    /**
     * @param array<array-key, string> $names
     */
    private static function sorted(array $names): self
    {
        ksort($names, \SORT_STRING);

        return new self(array_combine(array_map(strval(...), array_keys($names)), array_values($names)));
    }
}
