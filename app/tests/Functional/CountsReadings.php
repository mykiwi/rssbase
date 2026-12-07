<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedFailure;
use App\Repository\FeedReadingRepository;
use App\Tests\GetsServices;
use Doctrine\DBAL\Connection;

/**
 * Readings of the feeds that RssBase knows, as the worker counts them.
 *
 * @require-extends \Symfony\Bundle\FrameworkBundle\Test\KernelTestCase
 */
trait CountsReadings
{
    use GetsServices;

    /**
     * Readings of a feed that RssBase knows, at 10:00 in UTC on their days.
     *
     * @param array<string, list<?FeedFailure>> $days the result of each reading, null when it succeeded
     */
    private static function read(string $feed, array $days): void
    {
        $feedId = self::service(Connection::class)
            ->fetchOne('SELECT feed_id FROM feed WHERE url = :url', ['url' => $feed]);
        static::assertIsInt($feedId);
        foreach ($days as $day => $results) {
            foreach ($results as $result) {
                self::service(FeedReadingRepository::class)
                    ->countReading($feedId, $result, new \DateTimeImmutable("{$day}T10:00:00Z"));
            }
        }
    }
}
