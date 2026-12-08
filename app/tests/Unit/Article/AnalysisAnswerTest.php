<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article;

use App\Article\Analysis\AnalysisAnswer;
use App\Article\Analysis\InvalidAnswer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The answer of a language model, read as RssBase asked for it, or refused.
 */
final class AnalysisAnswerTest extends TestCase
{
    public function testTheTextsFollowTheirFlagsAndKeepTheirLengths(): void
    {
        $answer = AnalysisAnswer::fromArray([
            'kind' => 'editorial',
            'clickbait' => false,
            'suggested_title' => 'A title that no flag asked for',
            'question' => true,
            'short_answer' => '  ' . str_repeat('a', times: 2000) . '  ',
        ]);

        static::assertNull($answer->suggestedTitle);
        static::assertSame(str_repeat('a', AnalysisAnswer::SHORT_ANSWER_LENGTH), $answer->shortAnswer);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidAnswers(): iterable
    {
        yield 'a text' => ['This article sells a vacuum.'];
        yield 'an unknown kind' => [['kind' => 'advertorial', 'clickbait' => false, 'question' => false]];
        yield 'flags as text' => [['kind' => 'editorial', 'clickbait' => 'no', 'question' => 'no']];
        yield 'no question' => [['kind' => 'editorial', 'clickbait' => false]];
    }

    #[DataProvider('invalidAnswers')]
    public function testAnAnswerOutOfTheFormIsRefused(mixed $answer): void
    {
        $this->expectException(InvalidAnswer::class);

        AnalysisAnswer::fromArray($answer);
    }
}
