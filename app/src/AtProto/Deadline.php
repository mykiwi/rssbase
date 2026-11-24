<?php

declare(strict_types=1);

namespace App\AtProto;

use Psr\Clock\ClockInterface;

/**
 * When an operation of several requests must end. BoundedHttpClient limits each request: each one gets the time
 * left, so that a slow server cannot stretch the whole operation request after request.
 */
final readonly class Deadline
{
    private function __construct(
        private ClockInterface $clock,
        private float $at,
    ) {}

    public static function in(float $seconds, ClockInterface $clock): self
    {
        return new self($clock, self::now($clock) + $seconds);
    }

    /**
     * @return float the seconds left, zero or less once the deadline has passed
     */
    public function left(): float
    {
        return $this->at - self::now($this->clock);
    }

    private static function now(ClockInterface $clock): float
    {
        $now = $clock->now();

        return $now->getTimestamp() + ($now->getMicrosecond() / 1_000_000);
    }
}
