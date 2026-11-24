<?php

declare(strict_types=1);

namespace App\Tests;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The limiters count in a filesystem cache, which survives from one test to the next: each test starts
 * with all of its requests allowed.
 *
 * @require-extends KernelTestCase
 */
trait ResetsRateLimiters
{
    private static function resetRateLimiters(): void
    {
        $pool = static::getContainer()->get('cache.rate_limiter');
        static::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();
        static::ensureKernelShutdown();
    }
}
