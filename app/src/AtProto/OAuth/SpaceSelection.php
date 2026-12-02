<?php

declare(strict_types=1);

namespace App\AtProto\OAuth;

use App\AtProto\Identity\Did;

/**
 * The spaces that a permission of a scope selects: a type, an authority and a key, each of them possibly "*". The
 * authority "self" is the account that grants the permission.
 */
final readonly class SpaceSelection
{
    public const string ANY = '*';
    private const string SELF = 'self';

    public function __construct(
        private string $spaceType,
        private string $authority = self::SELF,
        private string $skey = self::ANY,
    ) {}

    /**
     * Whether every space that the requested selection names is one of these.
     */
    public function covers(self $requested, Did $account): bool
    {
        return (
            \in_array($this->spaceType, [self::ANY, $requested->spaceType], strict: true)
            && \in_array($this->skey, [self::ANY, $requested->skey], strict: true)
            && (
                self::ANY === $this->authority
                || self::authorityOf($this->authority, $account) === self::authorityOf($requested->authority, $account)
            )
        );
    }

    private static function authorityOf(string $authority, Did $account): string
    {
        return self::SELF === $authority ? $account->value : $authority;
    }
}
