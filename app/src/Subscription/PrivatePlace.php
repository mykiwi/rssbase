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
 * Where a new private subscription of the account goes: its library when the session may write it, or RssBase when its
 * provider does not serve spaces at all. A refusal, or a provider that did not answer clearly, keeps nothing in
 * RssBase.
 */
final readonly class PrivatePlace
{
    public function __construct(
        private SessionPds $session,
        private AccountPds $accountPds,
        private SpaceProbe $probe,
    ) {}

    /**
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws PrivateUnavailable
     */
    public function of(Did $did): Place
    {
        if ($this->session->grantsLibraryOf($did)) {
            return Place::Space;
        }

        $support = $this->probe->supportOf($this->accountPds->of($did));

        return SpaceSupport::Absent === $support ? Place::Local : throw new PrivateUnavailable($support);
    }
}
