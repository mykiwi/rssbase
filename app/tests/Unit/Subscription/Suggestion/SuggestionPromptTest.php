<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription\Suggestion;

use App\Subscription\Suggestion\FeedToCategorize;
use App\Subscription\Suggestion\SuggestionPrompt;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Platform\Message\UserMessage;

final class SuggestionPromptTest extends TestCase
{
    /**
     * The limiter "language_models" spaces the requests for 2,000 tokens each, of 4 characters or so.
     */
    public function testTheLongestFeedOfAReaderWithManyCategoriesStaysUnderTheQuota(): void
    {
        $categories = array_map(
            static fn(int $n): string => str_pad("Category {$n} ", length: 64, pad_string: 'c'),
            range(start: 1, end: SuggestionPrompt::CATEGORIES),
        );

        $messages = SuggestionPrompt::messages(
            new FeedToCategorize(
                str_repeat('Title ', times: 80),
                'https://letters.fake.test/' . str_repeat('path/', times: 400) . '?token=s3cr3t',
                array_fill(0, SuggestionPrompt::ARTICLES, str_repeat('A long title ', times: 40)),
                $categories,
                \array_slice($categories, offset: 0, length: 9),
            ),
            'en',
        );

        $sent =
            (string) $messages->getSystemMessage()?->getContent() . (string) self::text($messages->getUserMessage());
        static::assertLessThan(8000, mb_strlen($sent));
        static::assertStringContainsString($categories[8], $sent);
        static::assertStringNotContainsString('s3cr3t', $sent);
    }

    public function testAReaderWithoutCategoriesGetsNamesInTheLanguageOfTheSite(): void
    {
        $feed = new FeedToCategorize(title: null, siteUrl: null, articles: ["Un\ntitre"], categories: [], set: []);

        $messages = SuggestionPrompt::messages($feed, 'fr');

        static::assertStringContainsString('in French', (string) $messages->getSystemMessage()?->getContent());
        static::assertSame(<<<'TEXT'
            Categories of the reader: none
            Already set on the feed: none

            Last articles:
            - Un titre
            TEXT, self::text($messages->getUserMessage()));
        static::assertStringContainsString(
            'in English',
            (string) SuggestionPrompt::messages($feed, 'en')->getSystemMessage()?->getContent(),
        );
    }

    private static function text(?UserMessage $message): ?string
    {
        return $message?->asText();
    }
}
