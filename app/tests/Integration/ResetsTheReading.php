<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The feeds, their articles and the index of the accounts start empty: only the default suite uses its database and
 * its directory of contents (castor qa gives the e2e suite its own).
 */
trait ResetsTheReading
{
    private static function resetTheReading(Connection $connection, string $articlesDirectory): void
    {
        foreach (['account_feed', 'article', 'feed'] as $table) {
            $connection->executeStatement("DELETE FROM {$table}");
        }

        new Filesystem()->remove($articlesDirectory);
    }
}
