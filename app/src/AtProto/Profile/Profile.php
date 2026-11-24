<?php

declare(strict_types=1);

namespace App\AtProto\Profile;

use App\AtProto\Cid;

/**
 * What the public profile of an account shows of it. An account without a profile has neither name nor avatar.
 *
 * @see https://atproto.com/specs/xrpc
 */
final readonly class Profile
{
    public function __construct(
        public ?string $displayName = null,
        public ?Cid $avatar = null,
    ) {}
}
