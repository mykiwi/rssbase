<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\AtProto\JsonObject;

/**
 * What the fake PDS checks in a request about a space, once the access token passed: a grant of the space, and the
 * personal space of the account of the token.
 */
final class FakeSpaceAccess
{
    /**
     * The token must grant the space, and the request must name the personal space of the account.
     *
     * @param array{did: string, scope: string} $grant
     *
     * @return ?array{int, array<string, mixed>}
     */
    public static function refusal(array $grant, JsonObject $request): ?array
    {
        $granted = array_any(
            explode(' ', $grant['scope']),
            static fn(string $permission): bool => (
                str_starts_with($permission, 'space:' . FakeSpaces::TYPE . '?')
                || str_starts_with($permission, 'space:*')
            ),
        );
        if (!$granted) {
            return [403, ['error' => 'ScopeMissingError']];
        }

        $space = $request->string('space');
        $repo = $request->string('repo');
        if (
            null !== $space && $space !== "at:space/{$grant['did']}/" . FakeSpaces::TYPE . '/self'
            || null !== $repo && $repo !== $grant['did']
        ) {
            return [403, ['error' => 'InvalidRequest']];
        }

        return null;
    }

    /**
     * The parameters of a query, or the body of a procedure.
     *
     * @param array<string, mixed> $options
     */
    public static function request(string $url, array $options): JsonObject
    {
        if (\is_string($options['body'] ?? null) && '' !== $options['body']) {
            return JsonObject::fromJson($options['body']);
        }

        $query = [];
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        return new JsonObject($query);
    }
}
