<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * The last DPoP nonce that the PDS of the signed-in account gave. A PDS asks for its own nonce, distinct from the
 * one of the authorization server that AuthorizationFlow keeps: keeping it spares the request that asks for it on
 * each write.
 */
final class PdsNonce
{
    private const string KEY = 'atproto.pds_nonce';

    public static function of(SessionInterface $session): ?string
    {
        return self::text($session->get(self::KEY));
    }

    public static function keep(SessionInterface $session, ?string $nonce): void
    {
        if (null !== $nonce) {
            $session->set(self::KEY, $nonce);
        }
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) ? $value : null;
    }
}
