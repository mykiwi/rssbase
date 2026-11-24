<?php

declare(strict_types=1);

namespace App\Security;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Identity\Identity;
use App\AtProto\Identity\IdentityResolver;
use App\AtProto\OAuth\AuthorizationServerLocator;
use App\AtProto\OAuth\Exception\OAuthError;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Sends the visitor to the provider of the account they confirmed on the card of GuidedLogin.
 */
final readonly class ConfirmedDeparture
{
    public function __construct(
        private IdentityResolver $identities,
        private AuthorizationServerLocator $servers,
        private AuthorizationFlow $flow,
    ) {}

    /**
     * The card can be posted again long after it was shown, as Live signs it without an expiry: the account
     * must still be hosted where the card says, or a server it has left could answer for it.
     *
     * @throws AccountNotFound     when the card holds no account, or the account has moved since
     * @throws OAuthError
     * @throws ProviderUnreachable
     */
    public function start(Request $request, AccountToConfirm $account): RedirectResponse
    {
        $card = $account->asIdentity();
        $issuer = $account->asIssuer();

        if (null === $card || null === $issuer) {
            throw new AccountNotFound('The card holds no account.');
        }

        $current = $this->identities->resolveDid($card->did);

        if (!$this->servers->issuerOf($current->pds)->equals($issuer)) {
            throw new AccountNotFound(\sprintf('"%s" is no longer hosted by "%s".', $card->did, $issuer));
        }

        return $this->flow->start(
            $request,
            $this->servers->forIssuer($issuer),
            new Identity($card->did, $card->handle, $current->pds),
        );
    }
}
