<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\AtProto\Directory\AccountDirectory;
use App\AtProto\Directory\Suggestion;
use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Identity\Handle;
use App\AtProto\OAuth\Exception\OAuthError;
use App\Repository\AccountRepository;
use App\Security\AccountToConfirm;
use App\Security\GuidedLogin;
use App\Security\LoginFailure;
use App\Security\LoginSuggestions;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The login field with the accounts of the directory under it, then the card that confirms the account
 * before the visitor leaves for the provider, on the same page. Without JavaScript, the form posts to
 * LoginController::start, which leaves at once.
 */
#[AsLiveComponent]
final class LoginForm
{
    use DefaultActionTrait;

    #[LiveProp(writable: true)]
    public string $query = '';

    /** The translation key of why the last attempt failed. */
    #[LiveProp]
    public ?string $error = null;

    /** The account on the card, which the browser cannot change: Live signs the props it does not write. */
    #[LiveProp]
    public ?AccountToConfirm $account = null;

    /** The visitor came back from the card: the field takes the focus again. */
    #[LiveProp]
    public bool $returned = false;

    public function __construct(
        private readonly LoginSuggestions $suggestions,
        private readonly GuidedLogin $login,
        private readonly AccountRepository $accounts,
    ) {}

    /**
     * What the directory is asked, and what the suggestions highlight.
     */
    public function getTerm(): string
    {
        return Handle::normalizeInput($this->query);
    }

    /**
     * Under 2 characters, and on the card, the field has no list.
     */
    public function isSearching(): bool
    {
        return null === $this->account && \strlen($this->getTerm()) >= AccountDirectory::MIN_TERM_LENGTH;
    }

    /**
     * @return ?list<Suggestion> null when the field has no list: under 2 characters, on the card, or when
     *                           the directory did not answer, as nothing must then say why
     */
    public function getSuggestions(): ?array
    {
        return $this->isSearching() ? $this->suggestions->for($this->query) : null;
    }

    /**
     * @return ?string the handle that Continue sends, completed as the login completes it
     */
    public function getTypedHandle(): ?string
    {
        return Handle::tryFromInput($this->query)?->value;
    }

    #[LiveAction]
    public function continue(): void
    {
        $this->error = null;

        try {
            $account = $this->login->find($this->query);
            $account->signedInBefore = $this->accounts->hasSignedIn(Did::fromString($account->did));
            $this->account = $account;
            $this->returned = false;
        } catch (AccountNotFound) {
            $this->error = LoginFailure::accountNotFound()->getMessageKey();
        } catch (ProviderUnreachable) {
            $this->error = LoginFailure::providerUnreachable()->getMessageKey();
        }
    }

    #[LiveAction]
    public function confirm(Request $request): ?RedirectResponse
    {
        if (null === $this->account) {
            return null;
        }

        try {
            return $this->login->start($request, $this->account);
        } catch (AccountNotFound|OAuthError|ProviderUnreachable $failure) {
            $this->back();
            $this->error = ($failure instanceof AccountNotFound
                ? LoginFailure::failed()
                : LoginFailure::providerUnreachable())->getMessageKey();

            return null;
        }
    }

    #[LiveAction]
    public function back(): void
    {
        $this->account = null;
        $this->error = null;
        $this->returned = true;
    }
}
