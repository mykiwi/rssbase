<?php

declare(strict_types=1);

namespace App\Security;

use App\AtProto\Identity\Identity;

/**
 * What a provider authorized at the end of a login.
 */
final readonly class GrantedAccess
{
    /**
     * @param bool $canWrite whether the provider granted every write that RssBase requested, or less
     */
    public function __construct(
        public Identity $identity,
        public bool $canWrite,
    ) {}
}
