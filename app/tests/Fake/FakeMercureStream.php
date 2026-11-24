<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\AtProto\JsonObject;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The subscription to the hub in the tests in a browser, with what the hub checks: the cookie of the page, a token
 * that has not expired, and the topic that the page matches among those it grants. The stream ends at once, without
 * the updates published before it opened, which the "local" transport of the hub does not keep. The browser opens it
 * again after the delay of "retry", as when the hub closes a stream before its token expires.
 */
final class FakeMercureStream
{
    private const string COOKIE = 'mercure_access_token';

    public function __invoke(Request $request): Response
    {
        if (!self::grants($request->cookies->getString(self::COOKIE), $request->query->getString('match'))) {
            return new Response('', Response::HTTP_UNAUTHORIZED);
        }

        return new Response("retry: 300\n\n", headers: ['Content-Type' => 'text/event-stream']);
    }

    private static function grants(#[\SensitiveParameter] string $token, string $topic): bool
    {
        $jws = FakeJwt::parse($token);
        $claims = null === $jws ? new JsonObject([]) : FakeJwt::claims($jws);
        $grant = $claims->objects('authorization_details')[0] ?? new JsonObject([]);
        $topics = array_map(static fn(JsonObject $matcher): ?string => $matcher->string(
            'match',
        ), $grant->objects('topics'));

        return (
            (FakeJwt::expiry($token) ?? 0) > time()
            && \in_array('subscribe', $grant->strings('actions'), strict: true)
            && \in_array($topic, $topics, strict: true)
        );
    }
}
