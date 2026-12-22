<?php

declare(strict_types=1);

namespace App\Subscription\Suggestion;

use App\LanguageModel\LanguageModels;
use App\Mercure\AccountHub;
use App\Repository\AccountFeedSuggestions;
use App\Repository\CategorizedFeeds;
use Psr\Clock\ClockInterface;
use Sentry\Unit;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Asks the language model for the categories of a feed, keeps its answer on the subscription, and tells the pages of
 * the reader, after a failure too: the page says so without waiting for its delay. An answer that comes after that delay
 * is kept for the next opening of the screen.
 *
 * The call leaves no row in language_model_call: its request holds the categories of the reader. The metric
 * "category.suggestion" of Sentry counts each result: "suggested", "none" or "failed", "category.suggestion.delay"
 * measures the delay from the request of the page to the answer, and "category.suggestion.tokens" counts the tokens.
 */
#[AsMessageHandler]
final readonly class SuggestCategoriesHandler
{
    public function __construct(
        private AccountFeedSuggestions $suggestions,
        private CategorizedFeeds $feeds,
        private LanguageModels $models,
        private AccountHub $accounts,
        private ClockInterface $clock,
    ) {}

    public function __invoke(SuggestCategories $message): void
    {
        $feed = $this->feeds->findToCategorize(
            $message->did,
            $message->feedKey,
            SuggestionPrompt::ARTICLES,
            SuggestionPrompt::CATEGORIES,
        );
        // The account left the feed, or a search asked for again after its delay has the answer already.
        $state = $this->suggestions->state($message->did, $message->feedKey);
        if (null === $feed || null !== $state?->names($this->clock->now())) {
            return;
        }

        $answer = $this->models->isConfigured() ? $this->ask($feed, $message) : null;
        null === $answer
            ? $this->suggestions->abandonSearch($message->did, $message->feedKey, $message->askedAt)
            : $this->suggestions->save($message->did, $message->feedKey, $answer->names, $this->clock->now());
        $this->accounts->announce($message->did);
    }

    private function ask(FeedToCategorize $feed, SuggestCategories $message): ?SuggestionAnswer
    {
        $call = $this->models->ask(
            SuggestionPrompt::messages($feed, $message->locale),
            SuggestionPrompt::responseFormat(),
            SuggestionAnswer::fromArray(...),
        );

        $metrics = \Sentry\traceMetrics();
        $metrics->count('category.suggestion', value: 1, attributes: [
            'result' => match ($call->answer?->names) {
                null => 'failed',
                [] => 'none',
                default => 'suggested',
            },
        ]);
        $metrics->distribution(
            'category.suggestion.delay',
            value: $this->clock->now()->getTimestamp() - $message->askedAt->getTimestamp(),
            unit: Unit::second(),
        );
        if (null !== $call->tokens) {
            $metrics->count('category.suggestion.tokens', value: $call->tokens);
        }

        return $call->answer;
    }
}
