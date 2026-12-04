<?php

declare(strict_types=1);

namespace App\Subscription\Import;

enum ImportChoice: string
{
    case Public = 'public';
    case Private = 'private';
    case Ignore = 'ignore';

    /**
     * The choices that the form of the review sent, by line. A value that names no choice is left out.
     *
     * @param array<array-key, mixed> $posted
     *
     * @return array<int, self>
     */
    public static function byLine(array $posted): array
    {
        $choices = [];
        $named = array_filter(array_map(static fn(mixed $value): ?self => \is_string($value)
            ? self::tryFrom($value)
            : null, $posted));
        foreach ($named as $line => $choice) {
            $choices[(int) $line] = $choice;
        }

        return $choices;
    }
}
