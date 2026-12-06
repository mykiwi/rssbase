<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Repository\UnreadArticleRepository;
use App\Security\AtProtoUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The number of unread articles of the account, next to "Articles" in the header. A component that marks articles
 * emits CHANGED, and the count renders again. The list of articles emits it too when readings end: the count includes
 * the articles that they bring, which the list holds out until it opens again.
 */
#[AsLiveComponent]
final class UnreadCount
{
    use DefaultActionTrait;

    public const string CHANGED = 'readStateChanged';

    /**
     * The count stops there: the badge shows "999+" for it.
     */
    public const int CAP = 1000;

    public function __construct(
        private readonly UnreadArticleRepository $unread,
        private readonly Security $security,
    ) {}

    public function getCount(): int
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser ? $this->unread->countOf($user->did, self::CAP) : 0;
    }

    #[LiveListener(self::CHANGED)]
    public function recount(): void
    {
        // The listener renders the component again, which counts again.
    }
}
