<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\After;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The feeds, their articles, their analyses and their statistics, the read state, the index of the accounts, the
 * private subscriptions that RssBase keeps and the imports start empty: each suite has its own database and directory
 * of contents (castor qa runs them at the same time).
 *
 * @require-extends KernelTestCase
 */
trait ResetsTheReading
{
    private static function resetTheReading(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        foreach ([
            'unread_article',
            'read_article',
            'article_analysis',
            'language_model_call',
            'feed_day',
            'feed_section',
            'feed_reading_day',
            'shelved_article',
            'account_feed_category',
            'moved_feed',
            'account_feed',
            'article',
            'feed',
            'private_subscription',
            'opml_import_folder',
            'opml_import_line',
            'opml_import',
        ] as $table) {
            $connection->executeStatement("DELETE FROM {$table}");
        }

        // The directory of the suite, as ArticleBodies resolves it: castor qa gives the e2e suite its own.
        $directory = \is_string($_SERVER['ARTICLES_DIR'] ?? null) ? $_SERVER['ARTICLES_DIR'] : '';
        foreach (['kernel.project_dir', 'kernel.environment'] as $parameter) {
            $value = self::getContainer()->getParameter($parameter);
            $directory = str_replace("%{$parameter}%", \is_string($value) ? $value : '', $directory);
        }

        new Filesystem()->remove($directory);
    }

    /**
     * The private subscriptions that RssBase keeps leave with the test, before the kernel stops: a later test that resets
     * nothing would see them move to the library of Alice at her login. Her imports leave too: a running one replaces the
     * form of the file in "Subscriptions".
     */
    #[After(1)]
    protected function forgetTheKeptSubscriptions(): void
    {
        if (!static::$booted) {
            return;
        }

        $connection = self::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        foreach (['private_subscription', 'opml_import_folder', 'opml_import_line', 'opml_import'] as $table) {
            $connection->executeStatement("DELETE FROM {$table}");
        }
    }
}
