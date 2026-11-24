<?php

declare(strict_types=1);

namespace App\Tests;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The limiters count in a filesystem cache, which survives from one test to the next: each test starts
 * with all of its requests allowed. The kernel is left as it was found: a browser test needs it booted, and
 * a functional test needs it shut down before it creates its client.
 *
 * @require-extends KernelTestCase
 */
trait ResetsRateLimiters
{
    private static function resetRateLimiters(): void
    {
        $wasBooted = static::$booted;
        $pool = static::getContainer()->get('cache.rate_limiter');
        static::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();

        if (!$wasBooted) {
            static::ensureKernelShutdown();
        }
    }
}
