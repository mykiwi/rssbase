<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * @require-extends KernelTestCase
 */
trait GetsServices
{
    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(string $class): object
    {
        $service = self::getContainer()->get($class);

        return $service instanceof $class ? $service : throw new \LogicException("No service {$class}.");
    }
}
