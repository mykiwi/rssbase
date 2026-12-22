<?php

declare(strict_types=1);

namespace App\Subscription\Suggestion;

use App\LanguageModel\InvalidAnswer;
use App\Subscription\CategoryName;

/**
 * The answer of a language model about the categories of a feed, checked: the names that are valid categories, those
 * that it takes for categories of the reader first. SuggestedCategory compares them with the ones that the reader has.
 */
final readonly class SuggestionAnswer
{
    /**
     * More than a page shows: a name that the subscription gets later leaves its place to the next one.
     */
    public const int MAX = 6;

    /**
     * @param list<string> $names
     */
    private function __construct(
        public array $names,
    ) {}

    /**
     * @param mixed $answer the JSON of the answer, decoded
     *
     * @throws InvalidAnswer when the answer is not in the form of SuggestionPrompt::responseFormat()
     */
    public static function fromArray(mixed $answer): self
    {
        if (!\is_array($answer) || !\is_array($answer['existing'] ?? null) || !\is_array($answer['new'] ?? null)) {
            throw new InvalidAnswer('The answer lacks its lists of categories.');
        }

        $names = [];
        foreach (array_filter([...$answer['existing'], ...$answer['new']], \is_string(...)) as $typed) {
            $name = CategoryName::of($typed);
            if (null !== $name && !CategoryName::isTooLong($name)) {
                $names[CategoryName::fold($name)] ??= $name;
            }
        }

        return new self(\array_slice(array_values($names), offset: 0, length: self::MAX));
    }
}
