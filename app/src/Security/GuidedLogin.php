<?php

declare(strict_types=1);

namespace App\Security;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Identity\Handle;
use App\AtProto\Identity\IdentityResolver;
use App\AtProto\OAuth\AuthorizationServerLocator;
use App\AtProto\OAuth\Exception\OAuthError;
use App\AtProto\OAuth\Issuer;
use App\AtProto\Profile\ProfileReader;
use App\AtProto\Provider\ProviderCatalog;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The login of the page with JavaScript: the handle is resolved first, the visitor confirms the account
 * it leads to, and only then leaves for the provider.
 */
final readonly class GuidedLogin
{
    public function __construct(
        private IdentityResolver $identities,
        private AuthorizationServerLocator $servers,
        private ProfileReader $profiles,
        private ProviderCatalog $catalog,
        private AuthorizationFlow $flow,
    ) {}

    /**
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     */
    public function find(string $input): AccountToConfirm
    {
        $identity = $this->identities->resolveHandle(Handle::fromInput($input));
        $issuer = $this->servers->issuerOf($identity->pds);
        $profile = $this->profiles->read($identity);

        $account = new AccountToConfirm();
        $account->did = $identity->did->value;
        $account->handle = $identity->handle->value;
        $account->pds = $identity->pds->value;
        $account->issuer = $issuer->value;
        $account->provider = $this->providerName($issuer);
        $account->displayName = $profile->displayName;
        $account->avatar = $profile->avatar?->value;

        return $account;
    }

    /**
     * @throws AccountNotFound     when the card holds no account
     * @throws OAuthError
     * @throws ProviderUnreachable
     */
    public function start(Request $request, AccountToConfirm $account): RedirectResponse
    {
        $identity = $account->asIdentity();
        $issuer = $account->asIssuer();

        if (null === $identity || null === $issuer) {
            throw new AccountNotFound('The card holds no account.');
        }

        return $this->flow->start($request, $this->servers->forIssuer($issuer), $identity);
    }

    private function providerName(Issuer $issuer): string
    {
        $domain = (string) parse_url($issuer->value, \PHP_URL_HOST);
        $provider = $this->catalog->findByIssuer($issuer);

        return null === $provider ? $domain : "{$provider->name} ({$domain})";
    }
}
