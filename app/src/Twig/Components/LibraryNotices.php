<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Security\AtProtoUser;
use App\Subscription\LibraryAccess;
use App\Subscription\Place;
use App\Subscription\Subscription;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * What the private subscriptions of the account need: the access to its library, which the session may miss, and the
 * export of those that RssBase keeps.
 */
#[AsTwigComponent]
final class LibraryNotices
{
    /** @var list<Subscription> the subscriptions of the list, of which those that RssBase keeps */
    public array $subscriptions = [];

    public function __construct(
        private readonly Security $security,
        private readonly LibraryAccess $library,
    ) {}

    /**
     * Whether the session may not read the library that the provider of the account serves: the lists may miss
     * private subscriptions.
     */
    public function isLibraryMissing(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser && $this->library->isMissing($user->did);
    }

    /**
     * @return list<Subscription> the subscriptions that RssBase keeps, which export as OPML
     */
    public function getKept(): array
    {
        return array_values(array_filter(
            $this->subscriptions,
            static fn(Subscription $subscription): bool => Place::Local === $subscription->copies->place(),
        ));
    }
}
