<?php

declare(strict_types=1);

namespace App\AtProto\OAuth;

use App\AtProto\HttpsUrl;
use Jose\Component\Core\JWK;
use Jose\Component\KeyManagement\JWKFactory;
use Symfony\Component\Security\Http\OAuth2\Dpop\DpopProofFactory;

/**
 * The DPoP key of one session, which the tokens are bound to, and the last nonce the authorization
 * server gave.
 *
 * @see https://atproto.com/specs/oauth#dpop
 */
final readonly class DpopKey
{
    private function __construct(
        #[\SensitiveParameter]
        private string $jwk,
        public ?string $nonce,
    ) {}

    public static function generate(): self
    {
        return new self(json_encode(JWKFactory::createECKey('P-256'), \JSON_THROW_ON_ERROR), nonce: null);
    }

    public function withNonce(string $nonce): self
    {
        return new self($this->jwk, $nonce);
    }

    /**
     * Signs a proof for one request: each proof has its own "jti".
     */
    public function proof(string $method, HttpsUrl $url): string
    {
        return new DpopProofFactory(JWK::createFromJson($this->jwk))->createProof(
            $method,
            $url->value,
            nonce: $this->nonce,
        );
    }

    /**
     * Signs a proof for a request to a resource server, such as a PDS: it is bound to the access token ("ath"),
     * and carries the nonce of that server, which is not the nonce of the authorization server.
     *
     * @see https://datatracker.ietf.org/doc/html/rfc9449#section-7
     */
    public function resourceProof(
        string $method,
        HttpsUrl $url,
        #[\SensitiveParameter]
        string $accessToken,
        ?string $nonce,
    ): string {
        return new DpopProofFactory(JWK::createFromJson($this->jwk))->createProof(
            $method,
            $url->value,
            $accessToken,
            $nonce,
        );
    }

    /**
     * Keeps the private key out of dumps, the profiler included.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['nonce' => $this->nonce];
    }
}
