<?php

declare(strict_types=1);

namespace App\Subscription\Suggestion;

use App\AtProto\Identity\Did;

/**
 * Ask the language model for categories, for a reader who waits on the screen "Edit" of a feed.
 */
final readonly class SuggestCategories
{
    /**
     * @param string $locale the language of the site of the reader, for a reader without a category
     */
    public function __construct(
        public Did $did,
        public string $feedKey,
        public string $locale,
        public \DateTimeImmutable $askedAt,
    ) {}
}
