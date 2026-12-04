<?php

declare(strict_types=1);

namespace App\Subscription\Import;

/**
 * A feed of the file, as the review shows it: the user chooses what becomes of it.
 */
final readonly class ReviewLine
{
    public function __construct(
        public int $id,
        public ?string $folder,
        public ?string $title,
        public string $address,
        public ImportChoice $choice,
    ) {}
}
