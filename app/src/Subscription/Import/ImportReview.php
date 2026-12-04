<?php

declare(strict_types=1);

namespace App\Subscription\Import;

/**
 * The new feeds of a file, by folder, before the user chooses what becomes of them.
 */
final readonly class ImportReview
{
    /**
     * @param list<ReviewFolder> $folders
     * @param int                $invalid the outlines of the file whose address names no feed
     */
    public function __construct(
        public int $id,
        public array $folders,
        public int $count,
        public int $invalid,
    ) {}
}
