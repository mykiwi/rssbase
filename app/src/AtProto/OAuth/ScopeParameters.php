<?php

declare(strict_types=1);

namespace App\AtProto\OAuth;

/**
 * The parameters of a permission of a scope, after its "?": a name may come several times.
 *
 * @see https://atproto.com/specs/permission#permission-scope-string-syntax
 */
final class ScopeParameters
{
    /**
     * Not parse_str(): it keeps only the last value of a parameter repeated without "[]".
     *
     * @return array<string, non-empty-list<string>>
     */
    public static function of(string $query): array
    {
        $parameters = [];
        foreach (explode('&', $query) as $pair) {
            if ('' === $pair) {
                continue;
            }

            [$name, $value] = array_pad(explode('=', $pair, limit: 2), length: 2, value: '');
            $parameters[rawurldecode($name)][] = rawurldecode($value);
        }

        return $parameters;
    }
}
