<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * A feed of the account with the articles that it brought in a period, and those of them that the account read
 * (App\Repository\ReceivedArticles).
 */
final readonly class ReceivedFeed
{
    public function __construct(
        public string $key,
        public string $title,
        public int $received,
        public int $read,
    ) {}

    public function unread(): int
    {
        return $this->received - $this->read;
    }
}
