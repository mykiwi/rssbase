<?php

declare(strict_types=1);

namespace App\Subscription\Import;

/**
 * A line that the worker opens.
 */
final readonly class PendingLine
{
    public function __construct(
        public int $id,
        public string $address,
        public ImportChoice $choice,
    ) {}
}
