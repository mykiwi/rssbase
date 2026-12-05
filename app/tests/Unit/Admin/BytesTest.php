<?php

declare(strict_types=1);

namespace App\Tests\Unit\Admin;

use App\Admin\Bytes;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class BytesTest extends TestCase
{
    /** A division by 1,000 may differ from the decimal written here in its last bit. */
    private const float PRECISION = 1e-9;

    #[TestWith([0, 0, 'byte'])]
    #[TestWith([999, 999, 'byte'])]
    #[TestWith([1000, 1, 'kilobyte'])]
    #[TestWith([12_345_678, 12.345_678, 'megabyte'])]
    #[TestWith([1_500_000_000, 1.5, 'gigabyte'])]
    #[TestWith([2_000_000_000_000_000, 2000, 'terabyte'])]
    public function testASizeTakesTheLargestUnitBelowIt(int $bytes, float|int $size, string $unit): void
    {
        $bytes = Bytes::of($bytes);

        static::assertEqualsWithDelta($size, $bytes->size, self::PRECISION);
        static::assertSame($unit, $bytes->unit);
    }
}
