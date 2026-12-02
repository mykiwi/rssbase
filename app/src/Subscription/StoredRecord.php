<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * A copy of a subscription: where it lives, and its key there.
 */
final readonly class StoredRecord
{
    public function __construct(
        public Place $place,
        public string $key,
    ) {}
}
