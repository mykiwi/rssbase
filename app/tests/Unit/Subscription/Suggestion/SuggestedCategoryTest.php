<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription\Suggestion;

use App\Subscription\Suggestion\SuggestedCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the screen "Edit" shows of the names that a language model gave, for the categories that the reader has now.
 */
final class SuggestedCategoryTest extends TestCase
{
    /**
     * @return iterable<string, array{list<string>, array<array-key, string>, list<string>, list<string>}>
     */
    public static function suggestions(): iterable
    {
        $own = ['école' => 'École', 'sport' => 'sport', 'news' => 'News', 'tech' => 'Tech', 2026 => '2026'];

        yield 'the categories of the reader, as the reader writes them, and no new name with them' => [
            ['Books', 'ÉCOLE', 'Sport'],
            $own,
            [],
            ['École', 'sport'],
        ];
        yield 'without those that the subscription has' => [
            ['Sport', 'news', '2026'],
            $own,
            ['sport'],
            ['News', '2026'],
        ];
        yield 'none when the one that suits is set' => [['Sport', 'Books'], $own, ['sport'], []];
        yield 'three at most' => [['Sport', 'News', 'Tech', '2026'], $own, [], ['sport', 'News', 'Tech']];
        yield 'new names when no category suits' => [
            ['Books', 'Films', 'Music', 'Games'],
            $own,
            ['sport'],
            ['Books (new)', 'Films (new)', 'Music (new)'],
        ];
        yield 'never "aggregator" as a new name' => [['Aggregator', 'Books'], $own, [], ['Books (new)']];
        yield '"aggregator" for a reader who uses it' => [
            ['Aggregator'],
            ['aggregator' => 'aggregator'],
            [],
            ['aggregator'],
        ];
        yield 'nothing' => [[], $own, [], []];
    }

    /**
     * @param list<string>             $names
     * @param array<array-key, string> $own
     * @param list<string>             $set
     * @param list<string>             $shown
     */
    #[DataProvider('suggestions')]
    public function testThePageShows(array $names, array $own, array $set, array $shown): void
    {
        static::assertSame($shown, array_map(
            static fn(SuggestedCategory $category): string => $category->name . ($category->isNew ? ' (new)' : ''),
            SuggestedCategory::among($names, $own, $set),
        ));
    }
}
