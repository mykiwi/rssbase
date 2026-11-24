<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\Security\AtProtoUser;
use App\Subscription\Subscription;
use App\Subscription\Subscriptions;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * The feeds of the signed-in account, read in its repository at each render.
 */
#[AsTwigComponent]
final class FeedList
{
    public function __construct(
        private readonly Subscriptions $subscriptions,
        private readonly Security $security,
    ) {}

    /**
     * @return ?list<Subscription> null when the PDS of the account does not answer
     */
    public function getSubscriptions(): ?array
    {
        $user = $this->security->getUser();

        if (!$user instanceof AtProtoUser) {
            return [];
        }

        try {
            return $this->subscriptions->of($user->did);
        } catch (AccountNotFound|ProviderUnreachable) {
            return null;
        }
    }

    public function canWrite(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser && $user->canWrite;
    }
}
