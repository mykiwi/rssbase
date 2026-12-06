<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Mercure\Listening;

/**
 * The readings that the pages of an account wait for, since the window in which they listen opened
 * (App\Mercure\AccountListening).
 */
final readonly class AwaitedReadings
{
    /**
     * @param int $read    the feeds read since the window opened
     * @param int $waiting the feeds whose reading was asked for and has not ended
     */
    public function __construct(
        public int $read,
        public int $waiting,
        public Listening $listening,
    ) {}

    public function total(): int
    {
        return $this->read + $this->waiting;
    }

    public function percent(): int
    {
        return intdiv(100 * $this->read, max($this->total(), 1));
    }
}
