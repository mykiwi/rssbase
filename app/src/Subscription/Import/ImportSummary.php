<?php

declare(strict_types=1);

namespace App\Subscription\Import;

/**
 * Where the import of an account stands: what it wrote, and what remains.
 */
final readonly class ImportSummary
{
    /**
     * @param list<string> $failingKeys the feeds that did not answer at the opening
     * @param int          $pending     the lines that the worker has not opened yet
     * @param int          $ready       the lines that the worker opened, which wait to be written
     */
    public function __construct(
        public ImportState $state,
        public ImportCounts $counts,
        public array $failingKeys,
        public int $pending,
        public int $ready,
    ) {}

    public function isRunning(): bool
    {
        return ImportState::Running === $this->state;
    }

    /**
     * Whether enough lines wait for their writing to write them at once: many, or the last ones.
     */
    public function hasEnoughReady(): bool
    {
        return $this->ready >= ImportWriter::ENOUGH || $this->ready > 0 && 0 === $this->pending;
    }

    public function done(): int
    {
        return $this->counts->total();
    }

    public function total(): int
    {
        return $this->counts->total() + $this->pending + $this->ready;
    }
}
