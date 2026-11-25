<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The feeds, their articles and the index of the accounts start empty: only the default suite uses its database and
 * its directory of contents (castor qa gives the e2e suite its own).
 *
 * @require-extends KernelTestCase
 */
trait ResetsTheReading
{
    private static function resetTheReading(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        foreach (['account_feed', 'article', 'feed'] as $table) {
            $connection->executeStatement("DELETE FROM {$table}");
        }

        $root = self::getContainer()->getParameter('kernel.project_dir');
        new Filesystem()->remove((\is_string($root) ? $root : '') . '/var/articles_test');
    }
}
