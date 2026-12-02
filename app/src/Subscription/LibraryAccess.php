<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Space\SpaceProbe;
use App\AtProto\Space\SpaceSupport;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\Store\SessionPds;

/**
 * Whether the session may use the library of the account, and where a private subscription goes. RssBase does not
 * remember who has private subscriptions.
 */
final readonly class LibraryAccess
{
    public function __construct(
        private SessionPds $session,
        private AccountPds $accountPds,
        private SpaceProbe $probe,
    ) {}

    /**
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     */
    public function stateOf(Did $did): LibraryState
    {
        if ($this->session->grantsLibraryOf($did)) {
            return LibraryState::Granted;
        }

        if ($this->session->refusedLibraryOf($did)) {
            return LibraryState::Unavailable;
        }

        return match ($this->probe->supportOf($this->accountPds->of($did))) {
            SpaceSupport::Present => LibraryState::NotGranted,
            SpaceSupport::Absent => LibraryState::Unavailable,
            SpaceSupport::Unknown => LibraryState::Unknown,
        };
    }

    /**
     * Whether the session misses the access that approving RssBase again would give: the account may have private
     * subscriptions there that RssBase cannot show.
     */
    public function isMissing(Did $did): bool
    {
        try {
            return LibraryState::NotGranted === $this->stateOf($did);
        } catch (AccountNotFound|ProviderUnreachable) {
            return false;
        }
    }

    /**
     * Where a new private subscription goes: the library when the session may write it, or RssBase when the provider
     * offers none. A missing access, or a provider that did not answer clearly, keeps nothing in RssBase.
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws PrivateUnavailable
     */
    public function privatePlaceOf(Did $did): Place
    {
        $state = $this->stateOf($did);

        return match ($state) {
            LibraryState::Granted => Place::Space,
            LibraryState::Unavailable => Place::Local,
            LibraryState::NotGranted, LibraryState::Unknown => throw new PrivateUnavailable($state),
        };
    }
}
