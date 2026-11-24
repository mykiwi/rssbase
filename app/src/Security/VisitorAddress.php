<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;

/**
 * The address a limit counts a visitor by: an IPv4 address whole, an IPv6 address cut to its /64, as each
 * IPv6 client holds a whole /64 and could change addresses within it at will.
 */
final class VisitorAddress
{
    public static function of(?Request $request): string
    {
        $address = $request?->getClientIp();

        return null === $address ? '' : IpUtils::anonymize($address, v4Bytes: 0, v6Bytes: 8);
    }
}
