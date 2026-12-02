<?php

declare(strict_types=1);

namespace App\Tests\Fake;

/**
 * What a resource server of the fake network, such as the PDS, checks in a request: an access token that the fake
 * authorization server issued and that has not expired, and a DPoP proof bound to the token, signed by the key of
 * the token, with the nonce of the resource server.
 */
final readonly class FakeResourceAccess
{
    public function __construct(
        private FakeOAuthStore $store,
    ) {}

    /**
     * @param array<string, mixed> $options the options of the HTTP request, as the mock client gives them
     * @param string               $nonce   the nonce of the resource server
     * @param string               $method  the method of the request
     *
     * @return array{did: string, scope: string} what the token grants
     *
     * @throws FakeOAuthError
     */
    public function check(array $options, string $url, string $nonce, string $method = 'POST'): array
    {
        $token = substr(FakeField::header($options, name: 'Authorization') ?? '', offset: \strlen('DPoP '));
        $grant = $this->store->accessTokens[$token] ?? null;

        if (null === $grant || $grant['expires_at'] <= time()) {
            throw new FakeOAuthError('invalid_token');
        }

        $jkt = new FakeDpopVerifier($this->store)->checkProof(
            FakeField::header($options, name: 'DPoP'),
            $url,
            $nonce,
            $token,
            $method,
        );

        return (
            $jkt === $grant['jkt']
                ? ['did' => $grant['did'], 'scope' => $grant['scope']]
                : throw new FakeOAuthError('invalid_token')
        );
    }
}
