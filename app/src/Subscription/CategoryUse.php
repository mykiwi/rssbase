<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * A category of an account and how many of its feeds have it, as the list of the screen "Edit" shows it.
 */
final readonly class CategoryUse
{
    public function __construct(
        public string $name,
        public int $feeds,
    ) {}
}
