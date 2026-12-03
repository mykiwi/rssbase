<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\ArticlePage;
use App\Article\MarkedPage;
use App\Article\ReadState;
use App\AtProto\Identity\Did;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;

/**
 * Where the page of ArticleList starts, which the address shows, and "Mark this page as read", which moves it, with
 * its "Undo".
 */
trait MarksPagesRead
{
    use ComponentToolsTrait;

    /** Where the page starts, older than it: the cursor of App\Article\ListCursor. */
    #[LiveProp(url: true)]
    public ?string $before = null;

    /** Where the page ends, newer than it. */
    #[LiveProp(url: true)]
    public ?string $after = null;

    /** The page just marked as read, which "Undo" makes unread again: Live signs the props it does not write. */
    #[LiveProp]
    public ?MarkedPage $marked = null;

    /**
     * The unread articles that the page showed become read. "Articles" then shows the unread articles that followed
     * them, from its first page when none follows; the page of a feed shows its next page.
     *
     * @param string $ids the articles of the page, in RFC 4122 form, separated by commas
     */
    #[LiveAction]
    public function markPage(#[LiveArg] string $ids, ReadState $readState): void
    {
        $did = $this->did();
        if (null === $did) {
            return;
        }

        $next = $this->listsAFeed() ? $this->getPage()->older : null;
        $marked = $readState->markRead(
            $did,
            array_values(array_map(Uuid::fromString(...), array_filter(explode(',', $ids), Uuid::isValid(...)))),
        );
        if ([] === $marked) {
            return;
        }

        $this->marked = MarkedPage::of($marked, $this->before, $this->after);
        $this->emit(UnreadCount::CHANGED);
        if (null !== $next) {
            [$this->before, $this->after] = [(string) $next, null];

            return;
        }

        if (!$this->listsAFeed() && [] === $this->getPage()->lines) {
            [$this->before, $this->after] = [null, null];
        }
    }

    /**
     * "Undo": the articles of the page just marked become unread again, and the page shows again.
     */
    #[LiveAction]
    public function restore(ReadState $readState): void
    {
        $did = $this->did();
        $marked = $this->marked;
        if (null === $did || null === $marked) {
            return;
        }

        $readState->markUnread($did, $marked->ids());
        $this->emit(UnreadCount::CHANGED);
        [$this->before, $this->after] = [$marked->before, $marked->after];
        $this->marked = null;
    }

    /**
     * The delay of "Undo" passed: the page stays read.
     */
    #[LiveAction]
    public function forget(): void
    {
        $this->marked = null;
    }

    abstract public function getPage(): ArticlePage;

    abstract private function did(): ?Did;

    /**
     * Whether the list is the page of a feed, which shows its read articles too.
     */
    abstract private function listsAFeed(): bool;
}
