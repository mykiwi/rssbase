<?php

declare(strict_types=1);

namespace App\Article;

use Symfony\Component\Uid\Uuid;

/**
 * A place in the history, which the address of a page names: when the article was read, its date and its id. The
 * articles of a page marked as read at once share their date of reading, and keep the order of their dates among
 * them.
 */
final readonly class HistoryCursor implements \Stringable
{
    private const string FORMAT = '/^(\d{1,12})-(\d{1,12})-([0-9A-HJKMNP-TV-Z]{26})$/';

    public function __construct(
        public \DateTimeImmutable $readAt,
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
            return new self(
                new \DateTimeImmutable("@{$parts[1]}"),
                new \DateTimeImmutable("@{$parts[2]}"),
                Uuid::fromBase32($parts[3]),
            );
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    public function __toString(): string
    {
        return $this->readAt->getTimestamp() . '-' . $this->publishedAt->getTimestamp() . '-' . $this->id->toBase32();
    }
}
