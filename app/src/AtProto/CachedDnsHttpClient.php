<?php

declare(strict_types=1);

namespace App\AtProto;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

/**
 * Gives NoPrivateNetworkHttpClient the address of a host that a request found in the last minutes, for every worker.
 * The server keeps no DNS cache, and NoPrivateNetworkHttpClient forgets its own after each request: each request
 * asked the resolver again, 10 to 30 ms, sometimes half a second, before the traces of Sentry start.
 * NoPrivateNetworkHttpClient still checks the address it receives, and resolves the hosts of the redirections itself.
 */
final readonly class CachedDnsHttpClient implements HttpClientInterface
{
    /** @var \Closure(string): (list<string>|false) */
    private \Closure $resolve;

    /**
     * @param ?\Closure(string): (list<string>|false) $resolve the IPv4 addresses of a host, the first one used, as
     *                                                        NoPrivateNetworkHttpClient finds them
     */
    public function __construct(
        private HttpClientInterface $client,
        #[Autowire(service: 'cache.host_addresses')]
        private CacheItemPoolInterface $cache,
        ?\Closure $resolve = null,
    ) {
        $this->resolve = $resolve ?? gethostbynamel(...);
    }

    #[\Override]
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $host = parse_url($url, \PHP_URL_HOST);
        /** @var mixed $resolve */
        $resolve = $options['resolve'] ?? [];

        if (
            \is_string($host)
            && \is_array($resolve)
            && !\array_key_exists($host, $resolve)
            && false === filter_var(trim($host, characters: '[]'), \FILTER_VALIDATE_IP)
        ) {
            $address = $this->addressOf(strtolower($host));
            if (null !== $address) {
                $resolve[$host] = $address;
                $options['resolve'] = $resolve;
            }
        }

        return $this->client->request($method, $url, $options);
    }

    #[\Override]
    public function stream(iterable|ResponseInterface $responses, ?float $timeout = null): ResponseStreamInterface
    {
        return $this->client->stream($responses, $timeout);
    }

    #[\Override]
    public function withOptions(array $options): static
    {
        return new self($this->client->withOptions($options), $this->cache, $this->resolve);
    }

    /**
     * A host that does not resolve is not kept: the next request asks again, and the client says what failed.
     */
    private function addressOf(string $host): ?string
    {
        $item = $this->cache->getItem(hash('xxh128', $host));
        /** @var mixed $kept */
        $kept = $item->get();
        if ($item->isHit() && \is_string($kept)) {
            return $kept;
        }

        $addresses = ($this->resolve)($host);
        if (false === $addresses || [] === $addresses) {
            return null;
        }

        $this->cache->save($item->set($addresses[0]));

        return $addresses[0];
    }
}
