<?php

declare(strict_types=1);

namespace App\Security;

use App\AtProto\OAuth\ClientIdentity;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Whether the provider granted the session the access to the personal space that RssBase asks for. A session opened
 * before RssBase asked for it holds no such grant, and nothing was refused there.
 */
final readonly class SpaceAccess
{
    public function __construct(
        private AuthorizationFlow $flow,
        private ClientIdentity $clientIdentity,
    ) {}

    public function isGranted(SessionInterface $session): bool
    {
        $tokens = $this->flow->tokens($session);

        return null !== $tokens && $tokens->scope->grantsSpacesOf($this->clientIdentity->scope, $tokens->did);
    }
}
