<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * An answer that sends the reader to another address. A feed that moved leaves permanent redirections behind. A
 * temporary one (a signed address, a variant for a country) names an address that may not last.
 */
final readonly class Redirection
{
    private const array PERMANENT = [301, 308];

    private function __construct(
        public FeedAddress $to,
        public bool $permanent,
    ) {}

    /**
     * @return ?self null when the answer is not a redirection to the address of a feed
     */
    public static function of(int $status, ?string $location, FeedAddress $from): ?self
    {
        $to =
            $status >= 300 && $status < 400 && null !== $location
                ? FeedAddress::tryFrom(WebAddress::resolve($location, $from) ?? '')
                : null;

        return null === $to ? null : new self($to, \in_array($status, self::PERMANENT, strict: true));
    }
}
