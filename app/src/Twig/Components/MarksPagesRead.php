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
 * Where the page of ArticleList starts, which the address shows, and the last article that it holds: those that
 * arrive after it show at the next opening of the list, and the count of the header counts them meanwhile. "Mark this
 * page as read" moves the page, and the check of a line marks one article, with the "Undo" of both.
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

    /** The last article of RssBase when the list showed (App\Repository\ArrivedArticles). Null on a shelf. */
    #[LiveProp]
    public ?int $shownUpTo = null;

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
        $next = $this->showsReadArticles() || null !== $this->after ? $this->getPage()->older : null;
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

        if (!$this->showsReadArticles() && [] === $this->getPage()->lines) {
            [$this->before, $this->after] = [null, null];
        }
    }

    /**
     * The check of a line: the article becomes read and leaves "Read later" (ReadState::check), with the "Undo" of a
     * page, and the page stays where it starts. "Articles" and "Read later" no longer show the article, the other
     * lists show it toned down.
     *
     * @param string $id the article, in RFC 4122 form
     */
    #[LiveAction]
    public function markArticle(#[LiveArg] string $id, ReadState $readState): void
    {
        $did = $this->did();
        if (null === $did || !Uuid::isValid($id)) {
            return;
        }

        $marked = $readState->check($did, Uuid::fromString($id));
        if ([] !== $marked->shown()) {
            $this->marked = $marked->at($this->before, $this->after);
        }

        if ([] !== $marked->articles) {
            $this->emit(UnreadCount::CHANGED);
        }

        if (!$this->showsReadArticles() && [] === $this->getPage()->lines) {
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

        $readState->restore($did, $marked);
        $this->emit(UnreadCount::CHANGED);
        [$this->before, $this->after] = [$marked->before, $marked->after];
        $this->marked = null;
    }

    /**
     * An update of the hub while readings are under way: the list stays as it shows, and the count of the header
     * reads again the articles that the readings bring.
     */
    #[LiveAction]
    public function hearReadings(): void
    {
        $this->emit(UnreadCount::CHANGED);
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
     * Whether the list shows the read articles too: the page of a feed, or "Favorites".
     */
    abstract private function showsReadArticles(): bool;
}
