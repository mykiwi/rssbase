<?php

declare(strict_types=1);

namespace App\AtProto\Repo;

/**
 * The datetimes of records: RFC 3339 with a time zone, as the lexicons of AT Protocol write them. A loose parser would
 * read "now" or "tomorrow" in a record.
 *
 * @see https://atproto.com/specs/lexicon#datetime
 */
final class RecordDatetime
{
    private const string SYNTAX = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,9})?(Z|[+-]\d{2}:\d{2})$/';

    public static function read(?string $value): ?\DateTimeImmutable
    {
        if (null === $value || 1 !== preg_match(self::SYNTAX, $value)) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    public static function write(\DateTimeImmutable $datetime): string
    {
        return $datetime->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
