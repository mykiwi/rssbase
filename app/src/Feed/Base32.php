<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * Base32 in lowercase, without padding: the characters of a record key that every system accepts.
 *
 * @see https://www.rfc-editor.org/rfc/rfc4648#section-6
 */
final class Base32
{
    private const string ALPHABET = 'abcdefghijklmnopqrstuvwxyz234567';

    public static function encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(\ord($byte)), length: 8, pad_string: '0', pad_type: \STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($bits, length: 5) as $group) {
            $encoded .= substr(
                self::ALPHABET,
                offset: (int) bindec(str_pad($group, length: 5, pad_string: '0')),
                length: 1,
            );
        }

        return $encoded;
    }
}
