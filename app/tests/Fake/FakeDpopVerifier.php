<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\AtProto\JsonObject;
use App\AtProto\OAuth\Base64Url;
use Jose\Component\Core\JWK;

/**
 * Checks the DPoP proofs that the AT Protocol profile of OAuth requires on every request.
 */
final readonly class FakeDpopVerifier
{
    public function __construct(
        private FakeOAuthStore $store,
    ) {}

    /**
     * @param string  $nonce       the nonce that the server gave: the authorization server and the PDS give their own
     * @param ?string $accessToken the token that a request to a resource server carries, which the proof must name
     * @param string  $method      the method of the request, which the proof must name
     *
     * @return string the thumbprint of the key that signed the proof
     *
     * @throws FakeOAuthError
     */
    public function checkProof(
        ?string $proof,
        string $url,
        string $nonce,
        #[\SensitiveParameter]
        ?string $accessToken = null,
        string $method = 'POST',
    ): string {
        $jws = FakeJwt::parse($proof ?? '') ?? throw new FakeOAuthError('invalid_dpop_proof');
        $header = new JsonObject($jws->getSignature(0)->getProtectedHeader());
        $publicKey = $header->object('jwk') ?? new JsonObject([]);
        $claims = FakeJwt::claims($jws);

        $checks = [
            'dpop+jwt' === $header->string('typ'),
            'EC' === $publicKey->string('kty') && null === $publicKey->string('d'),
            $method === $claims->string('htm'),
            $url === $claims->string('htu'),
            abs(time() - ($claims->int('iat') ?? 0)) < 60,
            null === $accessToken
                || Base64Url::encode(hash('sha256', $accessToken, binary: true)) === $claims->string('ath'),
        ];

        if (\in_array(false, $checks, strict: true)) {
            throw new FakeOAuthError('invalid_dpop_proof');
        }

        $key = new JWK($publicKey->all());
        if (!FakeJwt::verify($jws, $key) || !$this->store->useJti(FakeField::text($claims, name: 'jti'))) {
            throw new FakeOAuthError('invalid_dpop_proof');
        }

        if ($claims->string('nonce') !== $nonce) {
            throw new FakeOAuthError('use_dpop_nonce');
        }

        return $key->thumbprint('sha256');
    }
}
