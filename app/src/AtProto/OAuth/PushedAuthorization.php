<?php

declare(strict_types=1);

namespace App\AtProto\OAuth;

use App\AtProto\HttpsUrl;

/**
 * An authorization request that the server accepted: what to keep until the visitor comes back, and
 * where to send them.
 */
final readonly class PushedAuthorization
{
    /**
     * @param bool $spacesRefused whether the server refused the permission of the spaces, so that the request went
     *                            without it
     */
    public function __construct(
        public PendingAuthorization $pending,
        public HttpsUrl $redirectUrl,
        public bool $spacesRefused,
    ) {}
}
