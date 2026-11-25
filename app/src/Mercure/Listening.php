<?php

declare(strict_types=1);

namespace App\Mercure;

/**
 * A page that listens on the topic of its account, until the subscriber token of the page expires.
 */
final readonly class Listening
{
    public function __construct(
        public string $topic,
        public \DateTimeImmutable $openedAt,
        public \DateTimeImmutable $endsAt,
    ) {}
}
