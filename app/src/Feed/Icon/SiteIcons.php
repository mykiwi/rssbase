<?php

declare(strict_types=1);

namespace App\Feed\Icon;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The icons of the sites that the articles link to elsewhere than the sites of their feeds (App\Article\LinkedSite),
 * by origin, with the feeds that their home pages announce. The worker looks for them (FindSiteIconHandler, and
 * App\Feed\Announced\ for the feeds) and keeps them in the shared cache for 30 days (config/packages/cache.yaml): a
 * site that no reading links to anymore is forgotten. A site not looked at yet shows the icon that browsers ask for at
 * its root.
 */
final readonly class SiteIcons
{
    public function __construct(
        #[Autowire(service: 'cache.site_icons')]
        private CacheItemPoolInterface $cache,
    ) {}

    public function of(string $origin): string
    {
        $home = $this->kept($origin);

        return (\is_array($home) ? $home['icon'] : $home) ?? "{$origin}/favicon.ico";
    }

    /**
     * @return ?list<array{url: string, title: string}> null when the cache does not hold the feeds of the site
     */
    public function feedsOf(string $origin): ?array
    {
        $home = $this->kept($origin);

        return \is_array($home) ? $home['feeds'] : null;
    }

    public function knows(string $origin): bool
    {
        return $this->cache->hasItem(self::key($origin));
    }

    public function found(string $origin, SiteHome $home): void
    {
        $this->cache->save($this->cache->getItem(self::key($origin))->set([
            'icon' => $home->icon,
            'feeds' => $home->feeds,
        ]));
    }

    /**
     * What found() kept: before the feeds, the icon alone, which may be null. Null when the cache does not hold the
     * site.
     *
     * @return array{icon: ?string, feeds: list<array{url: string, title: string}>}|string|null
     */
    private function kept(string $origin): array|string|null
    {
        /** @var array{icon: ?string, feeds: list<array{url: string, title: string}>}|string|null */
        return $this->cache->getItem(self::key($origin))->get();
    }

    /**
     * An origin holds characters that PSR-6 reserves, such as ":" and "/".
     */
    private static function key(string $origin): string
    {
        return hash('xxh128', $origin);
    }
}
