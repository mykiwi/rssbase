<?php

declare(strict_types=1);

namespace App\Feed\Icon;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The icons of the sites that the articles link to elsewhere than the sites of their feeds (App\Article\LinkedSite),
 * by origin. The worker looks for them (FindSiteIconHandler) and keeps them in the shared cache for 30 days
 * (config/packages/cache.yaml): a site that no reading links to anymore is forgotten. A site not looked at yet shows
 * the icon that browsers ask for at its root.
 */
final readonly class SiteIcons
{
    public function __construct(
        #[Autowire(service: 'cache.site_icons')]
        private CacheItemPoolInterface $cache,
    ) {}

    public function of(string $origin): string
    {
        /** @var ?string $icon what found() kept, or null when the cache does not hold the site */
        $icon = $this->cache->getItem(self::key($origin))->get();

        return $icon ?? "{$origin}/favicon.ico";
    }

    public function knows(string $origin): bool
    {
        return $this->cache->hasItem(self::key($origin));
    }

    public function found(string $origin, ?string $icon): void
    {
        $this->cache->save($this->cache->getItem(self::key($origin))->set($icon));
    }

    /**
     * An origin holds characters that PSR-6 reserves, such as ":" and "/".
     */
    private static function key(string $origin): string
    {
        return hash('xxh128', $origin);
    }
}
