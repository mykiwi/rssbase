<?php

declare(strict_types=1);

namespace App\AtProto;

/**
 * The address of a blob by its content, such as an avatar, in the base32 form the network writes it in.
 * It goes into URLs that RssBase builds: nothing but lowercase letters and digits passes.
 *
 * @see https://atproto.com/specs/data-model#link-and-cid-formats
 */
final readonly class Cid implements \Stringable
{
    private const string SYNTAX = '/^[a-z0-9]{8,128}$/';

    private function __construct(
        public string $value,
    ) {}

    public static function tryFrom(string $value): ?self
    {
        return 1 === preg_match(self::SYNTAX, $value) ? new self($value) : null;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
