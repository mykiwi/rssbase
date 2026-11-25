<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\ArticlePage;
use App\Article\ListCursor;
use App\Mercure\AccountListener;
use App\Mercure\Listening;
use App\Repository\ArticleRepository;
use App\Security\AtProtoUser;
use App\Subscription\FollowedFeeds;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A page of the articles of the feeds of the signed-in account, or of one of them, the most recent first. The address
 * of the page names where it starts: it stays the same when new articles arrive, and the back button of the browser
 * finds it again. While readings that the account waits for are under way, the list listens on the Mercure hub and
 * reads itself again.
 */
#[AsLiveComponent]
final class ArticleList
{
    use DefaultActionTrait;

    /** The key of the feed whose page this is, or null for the articles of all the feeds. */
    #[LiveProp]
    public ?string $feed = null;

    /** Where the page starts, older than it: the cursor of App\Article\ListCursor. */
    #[LiveProp]
    public ?string $before = null;

    /** Where the page ends, newer than it. */
    #[LiveProp]
    public ?string $after = null;

    /** The repository of the account did not answer: the list shows the feeds known at the last visit. */
    #[LiveProp]
    public bool $unavailable = false;

    #[LiveProp]
    public bool $hasSubscriptions = true;

    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly FollowedFeeds $followedFeeds,
        private readonly Security $security,
        private readonly AccountListener $listener,
    ) {}

    public function getPage(): ArticlePage
    {
        $user = $this->security->getUser();
        if (!$user instanceof AtProtoUser) {
            return new ArticlePage([], older: null, newer: null);
        }

        $after = ListCursor::tryFrom($this->after);
        if (null !== $after) {
            return ArticlePage::newerThan(
                $this->articles->findLines($user->did, $this->feed, before: null, after: $after),
                $after,
            );
        }

        $before = ListCursor::tryFrom($this->before);

        return ArticlePage::olderThan(
            $this->articles->findLines($user->did, $this->feed, $before, after: null),
            $before,
        );
    }

    /**
     * @return ?Listening null once no reading that the account waits for is under way: the page stops listening
     */
    public function getListening(): ?Listening
    {
        $user = $this->security->getUser();
        $listening = $this->listener->current();

        return null !== $listening
        && $user instanceof AtProtoUser
        && $this->followedFeeds->waitsForReadings($user->did, $listening->openedAt, $this->feed)
            ? $listening
            : null;
    }

    /**
     * Reads at once the feeds of the list that were not read in the last 5 minutes. Their articles come in at the head
     * of the first page as each reading ends.
     */
    #[LiveAction]
    public function refresh(): void
    {
        $user = $this->security->getUser();
        if ($user instanceof AtProtoUser) {
            $this->followedFeeds->refresh($user->did, $this->feed);
        }
    }

    /**
     * @return array<string, string> the parameters of the route of the page, without the cursor
     */
    public function getRouteParameters(): array
    {
        return null === $this->feed ? [] : ['key' => $this->feed];
    }
}
