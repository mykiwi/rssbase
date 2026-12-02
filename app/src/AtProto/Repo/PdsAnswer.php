<?php

declare(strict_types=1);

namespace App\AtProto\Repo;

use App\AtProto\HttpsUrl;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\JsonObject;
use App\AtProto\Repo\Exception\WriteRefused;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The answer of a PDS to a request that carries the access token of an account, with the nonce it gave.
 */
final readonly class PdsAnswer
{
    private const int UNAUTHORIZED = 401;
    private const int FORBIDDEN = 403;

    private function __construct(
        public int $status,
        public JsonObject $body,
        private string $authenticate,
        public ?string $nonce,
    ) {}

    /**
     * @param ?string $nonce the nonce of the request: an answer without one keeps it
     *
     * @throws ExceptionInterface
     */
    public static function of(ResponseInterface $response, ?string $nonce): self
    {
        $headers = $response->getHeaders(throw: false);

        try {
            $body = $response->toArray(throw: false);
        } catch (DecodingExceptionInterface) {
            // An answer without a JSON body still says what it means in its status and its headers.
            $body = [];
        }

        return new self(
            $response->getStatusCode(),
            new JsonObject($body),
            $headers['www-authenticate'][0] ?? '',
            $headers['dpop-nonce'][0] ?? $nonce,
        );
    }

    public function error(): ?string
    {
        return $this->body->string('error');
    }

    /**
     * A resource server names the error in its WWW-Authenticate header, and the PDS also in its body.
     *
     * @see https://datatracker.ietf.org/doc/html/rfc9449#section-9
     */
    public function asksForNonce(): bool
    {
        return (
            self::UNAUTHORIZED === $this->status
            && (
                str_contains($this->authenticate, 'use_dpop_nonce')
                || 'use_dpop_nonce' === $this->body->string('error')
            )
        );
    }

    /**
     * @throws WriteRefused
     * @throws ProviderUnreachable
     */
    public function nonceOrFail(HttpsUrl $url): ?string
    {
        if ($this->status >= 200 && $this->status < 300) {
            return $this->nonce;
        }

        if (!$this->asksForNonce() && \in_array($this->status, [self::UNAUTHORIZED, self::FORBIDDEN], strict: true)) {
            throw new WriteRefused(\sprintf(
                '"%s" refused the write: %s.',
                $url,
                $this->body->string('error') ?? $this->status,
            ));
        }

        throw new ProviderUnreachable(\sprintf('"%s" answered %d to the write.', $url, $this->status));
    }
}
