<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\ArticleLists;
use App\Article\ArticlePage;
use App\Article\ListCursor;
use App\Article\Shelf;
use App\AtProto\Identity\Did;
use App\Mercure\AccountListener;
use App\Mercure\Listening;
use App\Security\AtProtoUser;
use App\Subscription\FollowedFeeds;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A page of the unread articles of the signed-in account, of all the articles of one of its feeds, or of the articles
 * of one of its shelves, the most recent first. The address of the page names where it starts (MarksPagesRead): it stays the same when new articles arrive,
 * and the back button of the browser finds it again. While readings that the account waits for are under way, the
 * list listens on the Mercure hub and reads itself again.
 */
#[AsLiveComponent]
final class ArticleList
{
    use DefaultActionTrait;
    use MarksPagesRead;
    use ShelvesArticles;

    /** The key of the feed whose page this is, or null for the unread articles of all the feeds. */
    #[LiveProp]
    public ?string $feed = null;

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
        private readonly AccountListener $listener,
    ) {}

    public function getPage(): ArticlePage
    {
        $did = $this->did();
        if (null === $did) {
            return new ArticlePage([], older: null, newer: null);
        }

        $after = ListCursor::tryFrom($this->after);
        if (null !== $after) {
            return ArticlePage::newerThan(
                $this->lists->lines($did, $this->getList(), before: null, after: $after),
                $after,
            );
        }

        $before = ListCursor::tryFrom($this->before);

        return ArticlePage::olderThan($this->lists->lines($did, $this->getList(), $before, after: null), $before);
    }

    /**
     * @return ?Listening null once the page waits for nothing: no reading that a reader asked for is under way
     */
    public function getListening(): ?Listening
    {
        $did = $this->did();
        $listening = $this->listener->current();
        if (null === $listening || null === $did || null !== $this->shelf) {
            return null;
        }

        return $this->followedFeeds->waitsForReadings($did, $this->feed) ? $listening : null;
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
     * Reads at once the feeds of the list that were not read in the last 5 minutes. Their articles come in at the head
     * of the first page as each reading ends. A refresh under way is not asked for again.
     */
    #[LiveAction]
    public function refresh(): void
    {
        $did = $this->did();
        if (null !== $did && null === $this->shelf && null === $this->getListening()) {
            $this->followedFeeds->refresh($did, $this->feed);
        }
    }

    /**
     * @return array<string, string> the parameters of the route of the page, without the cursor
     */
    public function getRouteParameters(): array
    {
        return null === $this->feed ? [] : ['key' => $this->feed];
    }

    private function did(): ?Did
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser ? $user->did : null;
    }

    /**
     * The list of ArticleLists::lines(), which the page of an article follows.
     */
    public function getList(): ?string
    {
        return $this->shelf->value ?? $this->feed;
    }

    private function showsReadArticles(): bool
    {
        return null !== $this->feed || Shelf::Favorites === $this->shelf;
    }
}
