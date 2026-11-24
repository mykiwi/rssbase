<?php

declare(strict_types=1);

namespace App\AtProto\Repo;

use App\AtProto\Identity\Did;
use App\AtProto\JsonObject;

/**
 * A record read in a repository: its key in the collection, and its value.
 */
final readonly class Record
{
    /**
     * @see https://atproto.com/specs/record-key#record-key-syntax
     */
    private const string KEY_SYNTAX = '/^(?!\.{1,2}$)[A-Za-z0-9._:~-]{1,512}$/';

    private function __construct(
        public string $key,
        public JsonObject $value,
    ) {}

    /**
     * A record of listRecords or getRecord: its URI must name the repository and the collection that were asked.
     */
    public static function fromAnswer(JsonObject $answer, Did $did, string $collection): ?self
    {
        $prefix = "at://{$did->value}/{$collection}/";
        $uri = $answer->string('uri') ?? '';
        $key = str_starts_with($uri, $prefix) ? substr($uri, \strlen($prefix)) : '';
        $value = $answer->object('value');

        return 1 === preg_match(self::KEY_SYNTAX, $key) && null !== $value ? new self($key, $value) : null;
    }
}
