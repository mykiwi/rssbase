<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\ReadState;
use App\Security\AtProtoUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * "Mark as unread" on the page of an article, which opening the page marked as read: the article comes back in
 * "Articles" and leaves the history. Opening the page again marks it as read again.
 */
#[AsLiveComponent]
final class MarkUnread
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    /** The id of the article, in RFC 4122 form. */
    #[LiveProp]
    public string $article = '';

    /** The reader marked it as unread on this page. */
    #[LiveProp]
    public bool $done = false;

    public function __construct(
        private readonly Security $security,
    ) {}

    #[LiveAction]
    public function markUnread(ReadState $readState): void
    {
        $user = $this->security->getUser();
        if ($user instanceof AtProtoUser && Uuid::isValid($this->article)) {
            $readState->markUnread($user->did, [Uuid::fromString($this->article)]);
            $this->emit(UnreadCount::CHANGED);
            $this->done = true;
        }
    }
}
