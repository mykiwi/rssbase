<?php

declare(strict_types=1);

namespace App\Subscription\Import;

/**
 * The feeds that an import wrote in the account, by place, and those that the account followed already.
 */
final readonly class ImportCounts
{
    /**
     * @param int $keptLocally the private feeds that RssBase keeps, as the provider serves no spaces
     */
    public function __construct(
        public int $followedPublic,
        public int $followedPrivate,
        public int $keptLocally,
        public int $alreadyFollowed,
    ) {}

    public function total(): int
    {
        return $this->followedPublic + $this->followedPrivate + $this->keptLocally + $this->alreadyFollowed;
    }
}
