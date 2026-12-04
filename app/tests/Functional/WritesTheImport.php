<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedAddress;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The page of an import writes what the worker opened, as its Live Component does after each update of the worker.
 *
 * @require-extends WebTestCase
 */
trait WritesTheImport
{
    use ImportsAFile;
    use InteractsWithLiveComponents;

    /**
     * The page of the import, or "Articles" where the writing that ends the import leads, as a browser follows it.
     */
    private function write(): Crawler
    {
        $component = $this->createLiveComponent('ImportProgress', client: $this->client)->call('write');

        return $this->client->getResponse()->isRedirect()
            ? $this->client->followRedirect()
            : $component->render()->crawler();
    }

    private static function key(string $address): string
    {
        return (FeedAddress::tryFrom($address) ?? throw new \LogicException())->recordKey();
    }

    private static function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
