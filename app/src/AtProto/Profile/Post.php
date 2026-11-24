<?php

declare(strict_types=1);

namespace App\AtProto\Profile;

use App\AtProto\Identity\Did;
use App\AtProto\JsonObject;

final readonly class Post
{
    /**
     * @param string $rkey the key of the record in the repository of the account
     */
    public function __construct(
        public string $rkey,
        public string $text,
        public \DateTimeImmutable $createdAt,
    ) {}

    /**
     * @return ?self null for a reply, a post without text, or a record of another account
     *
     * @see https://docs.bsky.app/docs/api/com-atproto-repo-list-records
     */
    public static function fromRecord(JsonObject $record, Did $did): ?self
    {
        $value = $record->object('value') ?? new JsonObject([]);
        $rkey = self::rkeyOf($record->string('uri') ?? '', $did);
        $text = trim($value->string('text') ?? '');
        $createdAt = self::createdAt($value->string('createdAt') ?? '');

        if (null === $rkey || '' === $text || null === $createdAt || null !== $value->object('reply')) {
            return null;
        }

        return new self($rkey, $text, $createdAt);
    }

    /**
     * The key ends a link to the post: it must be a post of this account, in the syntax of a record key.
     *
     * @see https://atproto.com/specs/record-key
     */
    private static function rkeyOf(string $uri, Did $did): ?string
    {
        $prefix = "at://{$did->value}/app.bsky.feed.post/";
        $rkey = str_starts_with($uri, $prefix) ? substr($uri, \strlen($prefix)) : '';

        return 1 === preg_match('/^(?!\.{1,2}$)[A-Za-z0-9._:~-]{1,512}$/', $rkey) ? $rkey : null;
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
