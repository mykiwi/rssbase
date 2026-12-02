<?php

declare(strict_types=1);

namespace App\AtProto\Space;

use App\AtProto\Identity\Did;

/**
 * A space: its authority, its type and its key.
 *
 * @see https://github.com/bluesky-social/proposals/tree/main/0016-permissioned-data#addressing
 */
final readonly class SpaceRef implements \Stringable
{
    /**
     * The key of a space of which an account has one, as its own profile has the key "self".
     */
    private const string SELF = 'self';

    private function __construct(
        public Did $authority,
        public string $type,
        public string $key,
    ) {}

    /**
     * The space of this type that the account holds for itself.
     */
    public static function personal(Did $account, string $type): self
    {
        return new self($account, $type, self::SELF);
    }

    public function __toString(): string
    {
        return "at:space/{$this->authority}/{$this->type}/{$this->key}";
    }
}
