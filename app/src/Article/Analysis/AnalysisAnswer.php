<?php

declare(strict_types=1);

namespace App\Article\Analysis;

use App\LanguageModel\InvalidAnswer;

/**
 * The answer of a language model about an article, checked: the API of a model may enforce the schema of
 * AnalysisPrompt loosely, or not at all, and the article it read may try to steer it.
 */
final readonly class AnalysisAnswer
{
    public const int SUGGESTED_TITLE_LENGTH = 512;

    public const int SHORT_ANSWER_LENGTH = 1024;

    public function __construct(
        public ArticleKind $kind,
        public bool $clickbait,
        public ?string $suggestedTitle,
        public bool $question,
        public ?string $shortAnswer,
    ) {}

    /**
     * @param mixed $answer the JSON of the answer, decoded
     *
     * @throws InvalidAnswer when the answer is not in the form of AnalysisPrompt::responseFormat()
     */
    public static function fromArray(mixed $answer): self
    {
        if (!\is_array($answer)) {
            throw new InvalidAnswer('The answer is not an object.');
        }

        $kind = \is_string($answer['kind'] ?? null) ? ArticleKind::tryFrom($answer['kind']) : null;
        if (null === $kind || !\is_bool($answer['clickbait'] ?? null) || !\is_bool($answer['question'] ?? null)) {
            throw new InvalidAnswer('The answer lacks its kind, clickbait or question.');
        }

        $clickbait = true === $answer['clickbait'];
        $question = true === $answer['question'];

        return new self(
            $kind,
            $clickbait,
            $clickbait ? self::text($answer['suggested_title'] ?? null, self::SUGGESTED_TITLE_LENGTH) : null,
            $question,
            $question ? self::text($answer['short_answer'] ?? null, self::SHORT_ANSWER_LENGTH) : null,
        );
    }

    private static function text(mixed $value, int $length): ?string
    {
        if (!\is_string($value)) {
            return null;
        }

        $value = trim($value);

        return '' === $value ? null : mb_substr($value, start: 0, length: $length);
    }
}
