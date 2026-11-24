<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * The date of an entry, as RSS writes it (RFC 822, with a year of two or four digits) or as Atom and Dublin Core
 * write it (RFC 3339, or a date alone). The relative formats that PHP also reads, such as "tomorrow", are refused.
 *
 * @see https://www.rfc-editor.org/rfc/rfc822#section-5
 * @see https://www.rfc-editor.org/rfc/rfc3339#section-5.6
 */
final class EntryDate
{
    private const string RFC_3339 = '/^\d{4}-\d{2}-\d{2}(?:[Tt ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:[Zz]|[+-]\d{2}:?\d{2})?)?$/';

    private const string RFC_822 = '/^(?:[A-Za-z]{3,9},?\s*)?(\d{1,2})\s+([A-Za-z]{3,9})\.?\s+(\d{2}|\d{4})\s+(\d{1,2}:\d{2}(?::\d{2})?)\s*([+-]\d{4}|[A-Za-z]{1,5})?$/';

    /**
     * The zones of RFC 822 that PHP does not read as such. A military zone of one letter is read as UTC, as RFC 1123
     * advises for their ambiguous signs.
     */
    private const array ZONES = ['UT' => '+0000', 'Z' => '+0000'];

    /**
     * @return ?\DateTimeImmutable the date in UTC, or null when the text is no date of these formats
     */
    public static function read(string $text): ?\DateTimeImmutable
    {
        $text = trim($text);

        if (1 === preg_match(self::RFC_3339, $text)) {
            return self::parse($text);
        }

        $parts = [];
        if (1 !== preg_match(self::RFC_822, $text, $parts)) {
            return null;
        }

        [, $day, $month, $year, $time] = $parts;
        $zone = strtoupper($parts[5] ?? '');
        $zone = self::ZONES[$zone] ?? (1 === \strlen($zone) ? '+0000' : $zone);
        // The name of the day is left out: PHP would move the date to the next day of that name when it is wrong.
        return self::parse(trim("{$day} {$month} " . self::fourDigits($year) . " {$time} {$zone}"));
    }

    /**
     * RFC 822 writes the year with two digits, RFC 1123 with four.
     */
    private static function fourDigits(string $year): string
    {
        if (4 === \strlen($year)) {
            return $year;
        }

        return ((int) $year < 70 ? '20' : '19') . $year;
    }

    private static function parse(string $text): ?\DateTimeImmutable
    {
        try {
            $date = new \DateTimeImmutable($text, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }

        // A day that does not exist, such as February 30, is a warning: PHP would move it to March.
        $errors = \DateTimeImmutable::getLastErrors();
        if (false !== $errors && $errors['warning_count'] > 0) {
            return null;
        }

        return $date->setTimezone(new \DateTimeZone('UTC'));
    }
}
