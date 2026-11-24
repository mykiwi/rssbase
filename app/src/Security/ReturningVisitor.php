<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remembers in the browser that a login succeeded with it, so that the login page no longer explains what
 * a first visit needs to know. The cookie names no account: the login page still knows nothing of who uses
 * the browser, and a card shows the same account to anyone who types its handle.
 */
final class ReturningVisitor
{
    private const string COOKIE = 'signed_in_before';

    public static function of(Request $request): bool
    {
        return $request->cookies->has(self::COOKIE);
    }

    /**
     * Each login renews it, and signing out keeps it: it says that the browser served a login, not that one
     * is open.
     */
    public static function remember(Response $response): void
    {
        // The domain of the session cookie, which LocaleDomainListener sets for each request: both languages
        // read it.
        $domain = (string) ini_get('session.cookie_domain');

        $response->headers->setCookie(Cookie::create(
            self::COOKIE,
            value: '1',
            expire: new \DateTimeImmutable('+1 year'),
            domain: '' === $domain ? null : $domain,
        ));
    }
}
