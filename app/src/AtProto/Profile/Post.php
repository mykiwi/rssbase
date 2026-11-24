<?php

declare(strict_types=1);

namespace App\AtProto\Profile;

use App\AtProto\JsonObject;

final readonly class Post
{
    public function __construct(
        public string $text,
        public \DateTimeImmutable $createdAt,
    ) {}

    /**
     * @return ?self null for a reply or a post without text
     *
     * @see https://docs.bsky.app/docs/api/com-atproto-repo-list-records
     */
    public static function fromRecord(JsonObject $value): ?self
    {
        $text = trim($value->string('text') ?? '');
        $createdAt = self::createdAt($value->string('createdAt') ?? '');

        if ('' === $text || null === $createdAt || null !== $value->object('reply')) {
            return null;
        }

        return new self($text, $createdAt);
    }

    /**
     * The datetime format of AT Protocol, RFC 3339 with a timezone: DateTimeImmutable would also take "tomorrow".
     *
     * @see https://atproto.com/specs/lexicon#datetime
     */
    private static function createdAt(string $value): ?\DateTimeImmutable
    {
        if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/', $value)) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }
}
