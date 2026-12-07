<?php

declare(strict_types=1);

namespace App\Feed\Exception;

/**
 * The server answers that the address names nothing, or nothing anymore: 404 or 410.
 */
final class FeedNotFound extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status,
    ) {
        parent::__construct($message);
    }
}
