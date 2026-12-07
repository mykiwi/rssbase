<?php

declare(strict_types=1);

namespace App\Feed\Exception;

use App\Feed\FailureCause;

/**
 * The address does not answer: no server, an error, too many redirections, an address of a private network, or no
 * address at all.
 */
final class FeedUnreachable extends \RuntimeException
{
    /**
     * @param int|FailureCause $cause the status of the answer, or the cause of a failure without one
     */
    public function __construct(
        string $message,
        public readonly int|FailureCause $cause,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }
}
