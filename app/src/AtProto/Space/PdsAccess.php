<?php

declare(strict_types=1);

namespace App\AtProto\Space;

use App\AtProto\Identity\Pds;
use App\AtProto\OAuth\TokenSet;

/**
 * The PDS of an account, the tokens of its session, and the last DPoP nonce that the PDS gave, which each answer
 * updates: the caller keeps it for the next requests (App\Security\PdsNonce).
 */
final class PdsAccess
{
    public function __construct(
        public readonly Pds $pds,
        public readonly TokenSet $tokens,
        public ?string $nonce,
    ) {}
}
