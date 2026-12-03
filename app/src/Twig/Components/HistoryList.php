<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\HistoryCursor;
use App\Article\HistoryPage;
use App\Article\ReadState;
use App\Repository\ReadArticleRepository;
use App\Security\AtProtoUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A page of the history of the signed-in account, the last read first. Each line can become unread again, and leaves
 * the history then.
 */
#[AsLiveComponent]
final class HistoryList
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    /** Where the page starts, read before it: the cursor of App\Article\HistoryCursor. */
    #[LiveProp]
    public ?string $before = null;

    /** Where the page ends, read after it. */
    #[LiveProp]
    public ?string $after = null;

    /** The repository of the account did not answer: the history shows the feeds known at the last visit. */
    #[LiveProp]
    public bool $unavailable = false;

    public function __construct(
        private readonly ReadArticleRepository $read,
        private readonly Security $security,
    ) {}

    public function getPage(): HistoryPage
    {
        $user = $this->security->getUser();
        if (!$user instanceof AtProtoUser) {
            return new HistoryPage([], older: null, newer: null);
        }

        $after = HistoryCursor::tryFrom($this->after);
        if (null !== $after) {
            return HistoryPage::newerThan($this->read->findLines($user->did, before: null, after: $after), $after);
        }

        $before = HistoryCursor::tryFrom($this->before);

        return HistoryPage::olderThan($this->read->findLines($user->did, $before, after: null), $before);
    }

    #[LiveAction]
    public function markUnread(#[LiveArg] string $id, ReadState $readState): void
    {
        $user = $this->security->getUser();
        if ($user instanceof AtProtoUser && Uuid::isValid($id)) {
            $readState->markUnread($user->did, [Uuid::fromString($id)]);
            $this->emit(UnreadCount::CHANGED);
        }
    }
}
