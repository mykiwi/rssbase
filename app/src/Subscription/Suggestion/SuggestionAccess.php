<?php

declare(strict_types=1);

namespace App\Subscription\Suggestion;

use App\Security\AdminVoter;
use App\Security\AtProtoUser;
use App\Subscription\Subscription;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Whether the screen "Edit" shows suggestions of categories: to the accounts of ADMIN_DIDS only, while the quality of
 * the suggestions is judged.
 */
final readonly class SuggestionAccess
{
    public function __construct(
        private CategorySuggestions $suggestions,
        private Security $security,
    ) {}

    /**
     * @return ?string the key of the feed, null when the page shows no suggestions
     */
    public function feedOf(Subscription $subscription): ?string
    {
        $user = $this->security->getUser();
        if (!$user instanceof AtProtoUser || !$this->security->isGranted(AdminVoter::ADMIN)) {
            return null;
        }

        return null === $this->suggestions->state($user->did, $subscription->key()) ? null : $subscription->key();
    }
}
