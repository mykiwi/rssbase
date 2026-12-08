<?php

declare(strict_types=1);

namespace App\Admin;

/**
 * A number of bytes in the unit that suits it, by powers of 1,000 as the digital units of ICU that the message
 * admin.stats.bytes formats: 12.3 MB, 12,3 Mo.
 */
final readonly class Bytes
{
    private const array UNITS = ['byte', 'kilobyte', 'megabyte', 'gigabyte', 'terabyte'];

    private function __construct(
        /** The number itself, which the bars of the home of the administration compare. */
        public int $bytes,
        public float|int $size,
        public string $unit,
    ) {}

    public static function of(int $bytes): self
    {
        $size = $bytes;
        $power = 0;
        while ($size >= 1000 && $power < (\count(self::UNITS) - 1)) {
            $size /= 1000;
            ++$power;
        }

        return new self($bytes, $size, self::UNITS[$power]);
    }
}
