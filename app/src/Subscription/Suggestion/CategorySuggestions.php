<?php

declare(strict_types=1);

namespace App\Subscription\Suggestion;

use App\AtProto\Identity\Did;
use App\LanguageModel\LanguageModels;
use App\Mercure\AccountListener;
use App\Repository\AccountFeedSuggestions;
use App\Repository\CategorizedFeeds;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The categories that a language model suggests to a reader for a feed: the worker asks the model, and the page of the
 * reader listens for the end. The call never happens in the request of the page: it waits for its turn under the quota
 * of the model, then takes seconds.
 */
// The two tables it reads, the model, the worker that asks it, the page that listens and the time.
// @mago-expect lint:excessive-parameter-list
final readonly class CategorySuggestions
{
    public function __construct(
        private AccountFeedSuggestions $suggestions,
        private CategorizedFeeds $feeds,
        private LanguageModels $models,
        private MessageBusInterface $bus,
        private AccountListener $listener,
        private ClockInterface $clock,
    ) {}

    /**
     * @return ?SuggestionState null when nothing can be suggested: the model is off, the subscription is full, or
     *                          RssBase has no article of the feed
     */
    public function state(Did $did, string $feedKey): ?SuggestionState
    {
        $state = $this->models->isConfigured() ? $this->suggestions->state($did, $feedKey) : null;

        return $state?->canSuggest() ? $state : null;
    }

    /**
     * Starts a search, unless the suggestions kept still serve or a search of another page is under way.
     */
    public function search(Did $did, string $feedKey, string $locale): void
    {
        $now = $this->clock->now();
        $state = $this->state($did, $feedKey);
        if (null === $state || null !== $state->names($now)) {
            return;
        }

        $this->listener->open();
        if ($this->suggestions->takeSearch($did, $feedKey, $now)) {
            $this->bus->dispatch(new SuggestCategories($did, $feedKey, $locale, $now));
        }
    }

    /**
     * @return ?list<SuggestedCategory> null while there is no result
     */
    public function shown(Did $did, string $feedKey, SuggestionState $state): ?array
    {
        $names = $state->names($this->clock->now());

        return match ($names) {
            null => null,
            [] => [],
            default => SuggestedCategory::among(
                $names,
                $this->feeds->categoriesOf($did),
                $this->feeds->categoriesSetOn($did, $feedKey),
            ),
        };
    }

    public function secondsLeft(SuggestionState $state): int
    {
        return $state->secondsLeft($this->clock->now());
    }
}
