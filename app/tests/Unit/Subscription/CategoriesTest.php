<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription;

use App\Subscription\Categories;
use App\Subscription\CategoryName;
use PHPUnit\Framework\TestCase;

final class CategoriesTest extends TestCase
{
    public function testNamesEqualOnceFoldedAreOneCategoryWithTheFirstSpelling(): void
    {
        $decomposed = "E\u{0301}cole";

        $categories = Categories::of(['Sport', 'sport', 'SPORT', 'École', 'école', $decomposed]);

        static::assertSame(['Sport', 'École'], $categories->names());
        static::assertSame(CategoryName::fold('ÉCOLE'), CategoryName::fold($decomposed));
    }

    public function testANameIsOneLineWithoutTheSpacesAroundIt(): void
    {
        static::assertSame(['Tennis de table'], Categories::of(["  Tennis \n de\ttable  ", '   ', ''])->names());
        static::assertNull(CategoryName::of(" \n "));
    }

    public function testANameOfMoreThan64GraphemesIsLeftOut(): void
    {
        $longest = str_repeat('é', CategoryName::MAX_GRAPHEMES);

        static::assertFalse(CategoryName::isTooLong($longest));
        static::assertTrue(CategoryName::isTooLong($longest . 'a'));
        static::assertSame([$longest], Categories::of([$longest . 'a', $longest])->names());
    }

    public function testTheNamesAfterTheTenthAreLeftOut(): void
    {
        $names = array_map(static fn(int $n): string => "Category {$n}", range(start: 1, end: 12));

        $categories = Categories::of($names);

        static::assertCount(Categories::MAX, $categories->names());
        static::assertNotContains('Category 11', $categories->names());
        static::assertCount(Categories::MAX, $categories->with(['Another'])->names());
    }

    public function testTheNamesAreOrderedByTheirFoldedForm(): void
    {
        static::assertSame(['art', 'Sport', 'tech'], Categories::of(['tech', 'Sport', 'art'])->names());
        static::assertSame(['art', 'sport', 'tech'], Categories::of(['tech', 'Sport', 'art'])->folded());
    }

    public function testRenamingToAnExistingNameMakesOneCategory(): void
    {
        $categories = Categories::of(['Sprot', 'Sport', 'Tech']);

        static::assertSame(['sport', 'tech'], $categories->renamed('sprot', 'SPORT')->folded());
        static::assertSame(['SPORT', 'Tech'], $categories->renamed('sprot', 'SPORT')->names());
        static::assertSame(['Sport', 'Sprot', 'Tech'], $categories->renamed('Unknown', 'Other')->names());
    }

    public function testACategoryIsRemovedWhateverItsCase(): void
    {
        static::assertSame(['Tech'], Categories::of(['Sport', 'Tech'])->without('SPORT')->names());
    }
}
