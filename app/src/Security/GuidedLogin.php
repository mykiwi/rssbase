<?php

declare(strict_types=1);

namespace App\Security;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Identity\Handle;
use App\AtProto\Identity\IdentityResolver;
use App\AtProto\OAuth\AuthorizationServerLocator;
use App\AtProto\OAuth\Issuer;
use App\AtProto\Profile\Post;
use App\AtProto\Profile\ProfileReader;
use App\AtProto\Provider\ProviderCatalog;
use App\Repository\AccountRepository;

/**
 * The login of the page with JavaScript: the handle is resolved first, the visitor confirms the account
 * it leads to, and only then leaves for the provider, through ConfirmedDeparture.
 */
final readonly class GuidedLogin
{
    /**
     * Enough for the visitor to recognize the account, few enough for the card.
     */
    private const int POSTS = 3;

    /**
     * The web app of Bluesky shows any post of the network, from the DID of its account and its key.
     */
    private const string POST_URL = 'https://bsky.app/profile/%s/post/%s';

    public function __construct(
        private IdentityResolver $identities,
        private AuthorizationServerLocator $servers,
        private ProfileReader $profiles,
        private ProviderCatalog $catalog,
        private AccountRepository $accounts,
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
        $account->providerDomain = (string) parse_url($issuer->value, \PHP_URL_HOST);
        $account->provider = $this->providerName($issuer, $account->providerDomain);
        $account->displayName = $profile->displayName;
        $account->avatar = $profile->avatar?->value;
        $account->signedInBefore = $this->accounts->hasSignedIn($identity->did);
        // An account hidden from the visitors who are not signed in shows who it is, not what it wrote. The
        // owner of an account that signed in before recognizes it without its posts.
        $account->posts = $profile->hiddenFromVisitors || $account->signedInBefore
            ? []
            : array_map(
                static fn(Post $post): array => [
                    'text' => $post->text,
                    'at' => $post->createdAt->getTimestamp(),
                    'url' => \sprintf(self::POST_URL, $identity->did->value, $post->rkey),
                ],
                $this->profiles->latestPosts($identity, self::POSTS),
            );

        return $account;
    }

    private function providerName(Issuer $issuer, string $domain): string
    {
        $provider = $this->catalog->findByIssuer($issuer);

        return null === $provider ? $domain : "{$provider->name} ({$domain})";
    }
}
