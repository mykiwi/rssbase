<?php

declare(strict_types=1);

namespace App\Security;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\AtProto\Identity\Identity;
use App\AtProto\Identity\Pds;
use App\AtProto\OAuth\Issuer;

/**
 * The account that the card "Is this you?" shows, between the resolution of the handle and the departure
 * for the provider. Plain strings, as a prop of a live component: Live rebuilds it from the browser, and
 * signs it so that the browser cannot change it.
 */
final class AccountToConfirm
{
    public string $did = '';
    public string $handle = '';
    public string $pds = '';
    public string $issuer = '';

    /** The domain of the issuer: eurosky.social. */
    public string $providerDomain = '';

    /** "Eurosky (eurosky.social)", or the domain of the issuer alone. */
    public string $provider = '';

    public ?string $displayName = null;

    /** The CID of the avatar. */
    public ?string $avatar = null;

    /**
     * The latest posts of the account, the newest first: their text, their Unix time and their address.
     *
     * @var list<array{text: string, at: int, url: string}>
     */
    public array $posts = [];

    /** The account signed in to RssBase before, from any browser: the card leaves out what a first login needs. */
    public bool $signedInBefore = false;

    /**
     * @return ?Identity null when a value is not what it was when the handle was resolved
     */
    public function asIdentity(): ?Identity
    {
        $did = Did::tryFrom($this->did);
        $handle = Handle::tryFrom($this->handle);
        $pds = Pds::tryFrom($this->pds);

        return null === $did || null === $handle || null === $pds ? null : new Identity($did, $handle, $pds);
    }

    public function asIssuer(): ?Issuer
    {
        return Issuer::tryFrom($this->issuer);
    }
}
