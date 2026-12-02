<?php

declare(strict_types=1);

namespace App\Subscription\Store;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\PdsAccess;
use App\Security\AuthorizationFlow;
use App\Security\PdsNonce;
use App\Security\SpaceAccess;
use App\Security\SpacesRefusal;
use App\Subscription\AccountPds;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * The PDS of the signed-in account, with the tokens of the session and the last nonce of the PDS. Out of a request, as
 * in the worker, there is no session: nothing is written, and the library is not read.
 */
final readonly class SessionPds
{
    public function __construct(
        private RequestStack $requests,
        private AuthorizationFlow $flow,
        private AccountPds $accountPds,
        private SpaceAccess $spaceAccess,
    ) {}

    public function did(): ?Did
    {
        $session = $this->session();

        return null === $session ? null : $this->flow->tokens($session)?->did;
    }

    /**
     * Whether the session may read and write the library of this account.
     */
    public function grantsLibraryOf(Did $did): bool
    {
        $session = $this->session();

        return null !== $session && true === $this->did()?->equals($did) && $this->spaceAccess->isGranted($session);
    }

    /**
     * Whether the provider refused the permission of the library at the login of this session, for this account.
     */
    public function refusedLibraryOf(Did $did): bool
    {
        $session = $this->session();

        return null !== $session && true === $this->did()?->equals($did) && SpacesRefusal::of($session);
    }

    /**
     * @throws WriteRefused when the session holds no tokens
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     */
    public function access(): PdsAccess
    {
        $session = $this->session();
        $tokens = null === $session ? null : $this->flow->tokens($session);
        if (null === $session || null === $tokens) {
            throw new WriteRefused('The session holds no tokens.');
        }

        return new PdsAccess($this->accountPds->of($tokens->did), $tokens, PdsNonce::of($session));
    }

    public function keep(PdsAccess $access): void
    {
        $session = $this->session();
        if (null !== $session) {
            PdsNonce::keep($session, $access->nonce);
        }
    }

    private function session(): ?SessionInterface
    {
        $request = $this->requests->getCurrentRequest();

        return null !== $request && $request->hasSession() ? $request->getSession() : null;
    }
}
