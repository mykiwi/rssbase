<?php

declare(strict_types=1);

namespace App\Tests\Fake;

/**
 * The DPoP nonce of the fake PDS, which its repositories and its spaces share, as one server does.
 */
final class FakePdsNonce
{
    private static string $value = '';

    public static function reset(): void
    {
        self::$value = 'pds-nonce-' . bin2hex(random_bytes(4));
    }

    public static function value(): string
    {
        return self::$value;
    }
}
