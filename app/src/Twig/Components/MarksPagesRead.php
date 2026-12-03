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
     * The unread articles that the page showed become read, a page of them at most. Then the list shows what followed
     * the page: the older unread articles of "Articles", or the next page of a feed, and the first page of "Articles"
     * when nothing follows, as after a page that another tab marked.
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

        // A page reached by "Newer" shows the articles just newer than its cursor: the unread articles that followed it
        // start after its oldest line, as on the page of a feed, which keeps its read articles.
        $next = $this->listsAFeed() || null !== $this->after ? $this->getPage()->older : null;
        $marked = $readState->markRead($did, array_map(
            Uuid::fromString(...),
            \array_slice(
                array_values(array_filter(explode(',', $ids), Uuid::isValid(...))),
                offset: 0,
                length: ArticlePage::SIZE,
            ),
        ));
        if ([] !== $marked) {
            $this->marked = MarkedPage::of($marked, $this->before, $this->after);
            $this->emit(UnreadCount::CHANGED);
        }

        if (null !== $next) {
            [$this->before, $this->after] = [(string) $next, null];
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
