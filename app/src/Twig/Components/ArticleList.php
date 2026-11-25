<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\ArticlePage;
use App\Article\ListCursor;
use App\Repository\ArticleRepository;
use App\Security\AtProtoUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A page of the articles of the feeds of the signed-in account, or of one of them, the most recent first. The address
 * of the page names where it starts: it stays the same when new articles arrive, and the back button of the browser
 * finds it again.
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
        private readonly Security $security,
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
     * @return array<string, string> the parameters of the route of the page, without the cursor
     */
    public function getRouteParameters(): array
    {
        return null === $this->feed ? [] : ['key' => $this->feed];
    }
}
