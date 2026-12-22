<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription\Suggestion;

use App\LanguageModel\InvalidAnswer;
use App\Subscription\Suggestion\SuggestionAnswer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The names that a language model suggests, read as RssBase asked for them, or refused.
 */
final class SuggestionAnswerTest extends TestCase
{
    public function testOnlyTheValidNamesStayOnceEachThoseOfTheReaderFirst(): void
    {
        $answer = SuggestionAnswer::fromArray([
            'existing' => ["  Science\n fiction ", '', 42, 'École', str_repeat('a', times: 65)],
            'new' => ['école', 'SCIENCE FICTION', ['Nested'], '2026', 'Books', 'Films', 'Music', 'Games'],
        ]);

        static::assertSame(['Science fiction', 'École', '2026', 'Books', 'Films', 'Music'], $answer->names);
        static::assertSame([], SuggestionAnswer::fromArray(['existing' => [], 'new' => []])->names);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidAnswers(): iterable
    {
        yield 'a text' => ['Science'];
        yield 'one list' => [['Science', 'Books']];
        yield 'no new names' => [['existing' => ['Science']]];
        yield 'a name out of a list' => [['existing' => 'Science', 'new' => []]];
    }

    #[DataProvider('invalidAnswers')]
    public function testAnAnswerOutOfTheFormIsRefused(mixed $answer): void
    {
        $this->expectException(InvalidAnswer::class);

        SuggestionAnswer::fromArray($answer);
    }
}
