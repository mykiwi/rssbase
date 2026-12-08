<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\DidResolver;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Identity\Pds;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The PDS that hosts the repository of an account, read in its DID document and kept for the lifetime of the pool
 * (config/packages/cache.yaml): every render of "Articles" and "Subscriptions" reads the repository, and the directory
 * of DID documents takes a third of a second to answer.
 */
final readonly class AccountPds
{
    public function __construct(
        #[Autowire(service: 'cache.account_pds')]
        private CacheInterface $cache,
        private DidResolver $didResolver,
    ) {}

    /**
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     */
    public function of(Did $did): Pds
    {
        $endpoint = $this->cache->get(self::key($did), fn(): string => $this->didResolver->resolve($did)->pds->value);

        return Pds::tryFrom($endpoint) ?? throw new ProviderUnreachable(\sprintf('No PDS for "%s".', $did));
    }

    /**
     * Reads the DID document again, for a kept PDS that failed: the account may have moved to another one.
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     */
    public function refresh(Did $did): Pds
    {
        $this->cache->delete(self::key($did));

        return $this->of($did);
    }

    private static function key(Did $did): string
    {
        return hash('sha256', $did->value);
    }
}
