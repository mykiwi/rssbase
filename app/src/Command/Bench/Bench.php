<?php

declare(strict_types=1);

namespace App\Command\Bench;

/**
 * The names and dates that the parts of the bench database share (App\Command\BenchDatabaseCommand).
 */
final class Bench
{
    /** The reader whose pages the measures time. */
    public const string READER = 'did:plc:benchreader234567abcdefgh';

    /** The prefix of the addresses of the feeds of the reader. */
    public const string READER_FEEDS = 'site';

    /**
     * A date as the columns of the tables keep it, in UTC.
     */
    public static function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
