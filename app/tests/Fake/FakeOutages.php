<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The hosts of the fake network that do not answer, that refuse every request, or that ask for their DPoP nonce
 * without a body.
 */
final class FakeOutages
{
    /** @var list<string> */
    private static array $unreachableHosts = [];

    /** @var array<string, array{int, string}> the status and the error a host answers every request with */
    private static array $refusals = [];

    /** @var list<string> */
    private static array $bareNonceDemands = [];

    public static function reset(): void
    {
        self::$unreachableHosts = [];
        self::$refusals = [];
        self::$bareNonceDemands = [];
    }

    public static function makeUnreachable(string $host): void
    {
        self::$unreachableHosts[] = $host;
    }

    public static function refuseRequestsTo(string $host, int $status, string $error): void
    {
        self::$refusals[$host] = [$status, $error];
    }

    /**
     * The host asks for its nonce as the example of RFC 9449 does: a 401 with its headers, and no body.
     *
     * @see https://datatracker.ietf.org/doc/html/rfc9449#section-9
     */
    public static function askForNoncesWithoutBody(string $host): void
    {
        self::$bareNonceDemands[] = $host;
    }

    public static function bareNonceDemand(string $url, string $nonce): ?MockResponse
    {
        return (
            \in_array((string) parse_url($url, \PHP_URL_HOST), self::$bareNonceDemands, strict: true)
                ? new MockResponse('', [
                    'http_code' => 401,
                    'response_headers' => ['www-authenticate' => 'DPoP error="use_dpop_nonce"', 'dpop-nonce' => $nonce],
                ])
                : null
        );
    }

    /**
     * @return ?MockResponse the failure of the host of the URL, if it fails
     */
    public static function answer(string $url): ?MockResponse
    {
        $host = (string) parse_url($url, \PHP_URL_HOST);

        if (\in_array($host, self::$unreachableHosts, strict: true)) {
            return new MockResponse(info: ['error' => 'Connection refused.']);
        }

        $refusal = self::$refusals[$host] ?? null;

        return (
            null === $refusal ? null : new MockResponse(json_encode(['error' => $refusal[1]], \JSON_THROW_ON_ERROR), [
                    'http_code' => $refusal[0],
                    'response_headers' => [
                        'content-type' => 'application/json',
                        'dpop-nonce' => 'nonce-of-a-busy-server',
                    ],
                ])
        );
    }
}
