<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\ArticleLists;
use App\Article\ArticlePage;
use App\Article\ListCursor;
use App\Article\Shelf;
use App\AtProto\Identity\Did;
use App\Feed\Refresh\AwaitedReadings;
use App\Security\AtProtoUser;
use App\Subscription\FollowedFeeds;
use App\Subscription\FollowedFromChoice;
use App\Subscription\SiteProposals;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PreReRender;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\PostMount;

/**
 * A page of the unread articles of the signed-in account or of one of its categories, of all the articles of one of
 * its feeds, or of the articles of one of its shelves, the most recent first, under its title. The address of the page names where it starts
 * (MarksPagesRead), and the back button of the browser finds it again. The articles that arrive while the page shows
 * stay out of it until its next opening: the list does not change under the eyes of its reader. While readings that
 * the account waits for are under way, the line under the title shows their progress, and the list listens on the
 * Mercure hub for their ends.
 */
// Its parts, the page and the readings, then the actions of the page and of its lines, each set in its trait.
// @mago-expect lint:too-many-methods
#[AsLiveComponent]
final class ArticleList
{
    use DefaultActionTrait;
    use MarksPagesRead;
    use ShelvesArticles;
    use SubscribesToSites;

    #[LiveProp]
    public string $title = '';

    /** The address of the site of the feed, under the title. */
    #[LiveProp]
    public ?string $site = null;

    /** The key of the feed whose page this is, or null for a list of unread articles. */
    #[LiveProp]
    public ?string $feed = null;

    /** The folded name of the category whose unread articles this list shows. */
    #[LiveProp]
    public ?string $category = null;

    /** The shelf whose page this is, which no feed reads: no "Refresh", no "Mark this page as read". */
    #[LiveProp]
    public ?Shelf $shelf = null;

    /** The repository of the account did not answer: the list shows the feeds known at the last visit. */
    #[LiveProp]
    public bool $unavailable = false;

    public function __construct(
        private readonly ArticleLists $lists,
        private readonly FollowedFeeds $followedFeeds,
        private readonly Security $security,
        private readonly SiteProposals $proposals,
        private readonly FollowedFromChoice $followedFromChoice,
    ) {}

    /**
     * The last article that the list holds, set before each render: the props of a live component leave with the
     * attributes of its root, before the template reads the page. No article arrives on a shelf.
     */
    #[PostMount]
    #[PreReRender]
    public function holdArrivals(): void
    {
        $did = $this->did();
        if (null !== $did && null === $this->shelf) {
            $this->shownUpTo = $this->lists->shownUpTo(
                $did,
                $this->getList(),
                ListCursor::tryFrom($this->before),
                ListCursor::tryFrom($this->after),
                $this->shownUpTo,
            );
        }
    }

    public function getPage(): ArticlePage
    {
        $user = $this->user();
        if (null === $user) {
            return new ArticlePage([], older: null, newer: null);
        }

        $page = $this->lists->page(
            $user->did,
            $this->getList(),
            ListCursor::tryFrom($this->before),
            ListCursor::tryFrom($this->after),
            $this->shownUpTo,
        );

        return new ArticlePage($this->proposals->of($user, $page->lines), $page->older, $page->newer);
    }

    /**
     * @return ?AwaitedReadings null once the page waits for nothing: no reading that a reader asked for is under way
     */
    public function getReadings(): ?AwaitedReadings
    {
        $did = $this->did();

        return null === $did || null !== $this->shelf
            ? null
            : $this->followedFeeds->awaitedReadings($did, $this->feed, $this->category);
    }

    public function getFollowsAFeed(): bool
    {
        $did = $this->did();

        return null !== $did && $this->followedFeeds->followsAFeed($did);
    }

    /**
     * Whether a followed feed has an article: the list of the unread articles is then empty because all are read.
     */
    public function getHasArticles(): bool
    {
        $did = $this->did();

        return null !== $did && $this->lists->hasArticles($did);
    }

    /**
     * Reads at once the feeds of the list that were not read in the last 5 minutes. The articles that the readings
     * bring show at the next opening of the list, and the count of the header counts them: the readings that end
     * before this render, then those that the hub announces (hearReadings()). A refresh under way is not asked for
     * again.
     */
    #[LiveAction]
    public function refresh(): void
    {
        $did = $this->did();
        if (null !== $did && null === $this->shelf && null === $this->getReadings()) {
            $this->followedFeeds->refresh($did, $this->feed, $this->category);
            $this->emit(UnreadCount::CHANGED);
        }
    }

    private function did(): ?Did
    {
        return $this->user()?->did;
    }

    private function user(): ?AtProtoUser
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser ? $user : null;
    }

    private function followedFromChoice(): FollowedFromChoice
    {
        return $this->followedFromChoice;
    }

    /**
     * The list of ArticleLists::lines(), which the page of an article follows.
     */
    public function getList(): ?string
    {
        return (
            $this->shelf->value
            ?? $this->feed
            ?? (null === $this->category ? null : ArticleLists::CATEGORY . $this->category)
        );
    }

    private function showsReadArticles(): bool
    {
        return null !== $this->feed || Shelf::Favorites === $this->shelf;
    }
}
