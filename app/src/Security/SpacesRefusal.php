<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Whether the authorization server refused the permission of the spaces at the last login of the session, so that
 * RssBase asked without it: approving RssBase again would not give it.
 */
final class SpacesRefusal
{
    private const string KEY = 'atproto.spaces_refused';

    public static function of(SessionInterface $session): bool
    {
        return true === $session->get(self::KEY);
    }

    public static function keep(SessionInterface $session, bool $refused): void
    {
        $session->set(self::KEY, $refused);
    }
}
