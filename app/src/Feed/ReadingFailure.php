<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * A reading of a feed that failed: the kind of failure that readers see, and its cause, which only the administrators
 * see.
 */
final readonly class ReadingFailure
{
    /**
     * @param int|FailureCause $cause the status of the answer, or the cause of a failure without one
     */
    public function __construct(
        public FeedFailure $failure,
        public int|FailureCause $cause,
    ) {}

    /**
     * The cause as the feed keeps it: the status, "403", or the value of FailureCause, "timeout".
     */
    public function storedCause(): string
    {
        return \is_int($this->cause) ? (string) $this->cause : $this->cause->value;
    }
}
