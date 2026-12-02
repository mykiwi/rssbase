<?php

declare(strict_types=1);

namespace App\AtProto\Space;

use App\AtProto\Identity\Pds;
use App\AtProto\JsonObject;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Tells whether a PDS serves spaces, from a request without a token: com.atproto.space.authorizeSpaceSync takes no
 * token and only POST, so a PDS that has the method refuses the GET as an invalid request. A PDS without it asks for
 * a token for any unknown method, or answers that it does not implement it. With a token, both would answer 403.
 *
 * The answer is kept an hour, as the PDS of an account (config/packages/cache.yaml). An answer that does not tell is
 * kept a minute: the pages that ask while the PDS is in trouble do not each wait for it.
 */
final readonly class SpaceProbe
{
    private const string METHOD = '/xrpc/com.atproto.space.authorizeSpaceSync';

    private const float MAX_DURATION = 5.0;

    private const int UNCLEAR_LIFETIME = 60;

    private const int INVALID_REQUEST = 400;

    /**
     * Asking for a token, not finding the method, not implementing it.
     */
    private const array WITHOUT_THE_METHOD = [401, 404, 501];

    public function __construct(
        #[Autowire(service: 'atproto.client')]
        private HttpClientInterface $client,
        #[Autowire(service: 'cache.space_support')]
        private CacheInterface $cache,
    ) {}

    public function supportOf(Pds $pds): SpaceSupport
    {
        $support = $this->cache->get(hash('sha256', (string) $pds), function (ItemInterface $item) use ($pds): string {
            $support = $this->probe($pds);
            if (SpaceSupport::Unknown === $support) {
                $item->expiresAfter(self::UNCLEAR_LIFETIME);
            }

            return $support->value;
        });

        return SpaceSupport::tryFrom($support) ?? SpaceSupport::Unknown;
    }

    private function probe(Pds $pds): SpaceSupport
    {
        try {
            $response = $this->client->request('GET', $pds->url(self::METHOD)->value, [
                'max_duration' => self::MAX_DURATION,
            ]);
            $status = $response->getStatusCode();
            $error = new JsonObject($response->toArray(throw: false))->string('error');
        } catch (ExceptionInterface) {
            return SpaceSupport::Unknown;
        }

        return match (true) {
            'MethodNotImplemented' === $error,
            \in_array($status, self::WITHOUT_THE_METHOD, strict: true),
                => SpaceSupport::Absent,
            self::INVALID_REQUEST === $status => SpaceSupport::Present,
            default => SpaceSupport::Unknown,
        };
    }
}
