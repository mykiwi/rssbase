<?php

declare(strict_types=1);

namespace App\AtProto\Profile;

use App\AtProto\Cid;
use App\AtProto\HttpsUrl;
use App\AtProto\Identity\Identity;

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

    /**
     * @return ?HttpsUrl where the PDS of the account serves the image of the avatar
     */
    public function avatarUrl(Identity $identity): ?HttpsUrl
    {
        if (null === $this->avatar) {
            return null;
        }

        return $identity
            ->pds
            ->url('/xrpc/com.atproto.sync.getBlob')
            ->withQuery(http_build_query(['did' => $identity->did->value, 'cid' => $this->avatar->value]));
    }
}
