<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Mercure\AccountListener;
use App\Mercure\Listening;
use App\Security\AdminVoter;
use App\Security\AtProtoUser;
use App\Subscription\Suggestion\CategorySuggestions;
use App\Subscription\Suggestion\SuggestedCategory;
use App\Subscription\Suggestion\SuggestionState;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * "AI suggestions", at the top of the list of the categories of the screen "Edit", for the accounts of ADMIN_DIDS: the
 * search starts as the reader enters the field (categories_field_controller.js), then the page listens until the
 * worker answers. The field and its categories are out of the component: no render touches what the reader types or
 * checks.
 */
#[AsLiveComponent]
#[IsGranted(AdminVoter::ADMIN)]
final class SuggestedCategories
{
    use DefaultActionTrait;

    #[LiveProp]
    public string $feedKey = '';

    /** This page asked for a search: once it has failed, only the next opening of the screen asks again. */
    #[LiveProp]
    public bool $searched = false;

    private ?SuggestionState $state = null;

    public function __construct(
        private readonly CategorySuggestions $suggestions,
        private readonly AccountListener $listener,
        private readonly Security $security,
    ) {}

    #[LiveAction]
    public function search(Request $request): void
    {
        $user = $this->security->getUser();
        if ($user instanceof AtProtoUser && !$this->searched && null === $this->getShown()) {
            $this->searched = true;
            $this->suggestions->search($user->did, $this->feedKey, $request->getLocale());
            $this->state = null;
        }
    }

    /**
     * @return ?list<SuggestedCategory> null while there is no result
     */
    public function getShown(): ?array
    {
        $user = $this->security->getUser();
        $state = $this->state();

        return $user instanceof AtProtoUser && null !== $state
            ? $this->suggestions->shown($user->did, $this->feedKey, $state)
            : null;
    }

    /**
     * The seconds left to the search that this page waits for, 0 when it waits for none.
     */
    public function getSecondsLeft(): int
    {
        $state = $this->state();

        return $this->searched && null !== $state ? $this->suggestions->secondsLeft($state) : 0;
    }

    public function getListening(): ?Listening
    {
        return $this->getSecondsLeft() > 0 ? $this->listener->current() : null;
    }

    private function state(): ?SuggestionState
    {
        $user = $this->security->getUser();

        return $this->state ??= $user instanceof AtProtoUser
            ? $this->suggestions->state($user->did, $this->feedKey)
            : null;
    }
}
