<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Space\SpaceProbe;
use App\AtProto\Space\SpaceSupport;
use App\Subscription\Store\SessionPds;

/**
 * Whether the session misses the access to the library of the account while its provider serves spaces: the account
 * may have private subscriptions there that RssBase cannot show. RssBase does not remember who has some.
 */
final readonly class LibraryAccess
{
    public function __construct(
        private SessionPds $session,
        private AccountPds $accountPds,
        private SpaceProbe $probe,
    ) {}

    public function isMissing(Did $did): bool
    {
        if ($this->session->grantsLibraryOf($did)) {
            return false;
        }

        try {
            return SpaceSupport::Present === $this->probe->supportOf($this->accountPds->of($did));
        } catch (AccountNotFound|ProviderUnreachable) {
            return false;
        }
    }
}
