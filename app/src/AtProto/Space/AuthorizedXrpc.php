<?php

declare(strict_types=1);

namespace App\AtProto\Space;

use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\PdsAnswer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Calls the PDS of an account with its access token, a DPoP proof bound to the token, and the nonce of the PDS, which
 * is not the nonce of the authorization server. The proof names the address without its query, as DPoP requires.
 *
 * @see https://atproto.com/specs/oauth#requests-to-resource-servers
 */
final readonly class AuthorizedXrpc
{
    public function __construct(
        #[Autowire(service: 'atproto.client')]
        private HttpClientInterface $client,
    ) {}

    /**
     * Sends the request once more when the PDS asks for its nonce, and keeps the last nonce in the access.
     *
     * @throws ProviderUnreachable
     */
    public function send(PdsAccess $access, XrpcCall $call): PdsAnswer
    {
        $answer = $this->sendOnce($access, $call);

        if ($answer->asksForNonce() && $answer->nonce !== $access->nonce) {
            $access->nonce = $answer->nonce;
            $answer = $this->sendOnce($access, $call);
        }

        $access->nonce = $answer->nonce;

        return $answer;
    }

    /**
     * @throws ProviderUnreachable
     */
    private function sendOnce(PdsAccess $access, XrpcCall $call): PdsAnswer
    {
        $url = $access->pds->url("/xrpc/{$call->nsid}");
        $token = $access->tokens->accessToken();

        try {
            $response = $this->client->request($call->method, $url->value, [
                'query' => array_filter($call->parameters, static fn(int|string|null $value): bool => null !== $value),
                'headers' => [
                    'Authorization' => 'DPoP ' . $token,
                    'DPoP' => $access->tokens->dpopKey->resourceProof($call->method, $url, $token, $access->nonce),
                ],
                ...(null === $call->body ? [] : ['json' => $call->body]),
                ...(null === $call->maxDuration ? [] : ['max_duration' => $call->maxDuration]),
            ]);

            return PdsAnswer::of($response, $access->nonce);
        } catch (ExceptionInterface $exception) {
            throw new ProviderUnreachable(\sprintf('"%s" does not answer.', $url), previous: $exception);
        }
    }
}
