<?php

declare(strict_types=1);

namespace App\Article;

use Symfony\Component\Uid\Uuid;

/**
 * A place in a list of articles, which the address of a page names: the date of an article and its id. A page that
 * starts there stays the same when newer articles arrive.
 */
final readonly class ListCursor implements \Stringable
{
    private const string FORMAT = '/^(\d{1,12})-([0-9A-HJKMNP-TV-Z]{26})$/';

    public function __construct(
        public \DateTimeImmutable $publishedAt,
        public Uuid $id,
    ) {}

    public static function tryFrom(?string $value): ?self
    {
        $parts = [];
        if (null === $value || 1 !== preg_match(self::FORMAT, $value, $parts)) {
            return null;
        }

        try {
            return new self(new \DateTimeImmutable("@{$parts[1]}"), Uuid::fromBase32($parts[2]));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    public function __toString(): string
    {
        return $this->publishedAt->getTimestamp() . '-' . $this->id->toBase32();
    }
}
