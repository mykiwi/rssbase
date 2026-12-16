<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\ArticleLine;
use App\Article\ArticleLists;
use App\Article\HistoryCursor;
use App\Article\HistoryPage;
use App\Article\ReadLine;
use App\AtProto\Identity\Did;
use App\Repository\ReadArticleRepository;
use App\Security\AtProtoUser;
use App\Subscription\FollowedFromChoice;
use App\Subscription\SiteProposals;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A page of the history of the signed-in account, the last read first, whose lines go on the shelves of the account
 * and propose to follow the sites that they name.
 */
#[AsLiveComponent]
final class HistoryList
{
    use DefaultActionTrait;
    use ShelvesArticles;
    use SubscribesToSites;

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
        private readonly SiteProposals $proposals,
        private readonly FollowedFromChoice $followedFromChoice,
    ) {}

    public function getPage(): HistoryPage
    {
        $user = $this->user();
        if (null === $user) {
            return new HistoryPage([], older: null, newer: null);
        }

        $after = HistoryCursor::tryFrom($this->after);
        $before = HistoryCursor::tryFrom($this->before);
        $page = null === $after
            ? HistoryPage::olderThan($this->read->findLines($user->did, $before, after: null), $before)
            : HistoryPage::newerThan($this->read->findLines($user->did, before: null, after: $after), $after);
        $lines = $this->proposals->of($user, array_map(
            static fn(ReadLine $read): ArticleLine => $read->line,
            $page->lines,
        ));

        return new HistoryPage(
            array_map(
                static fn(ReadLine $read, ArticleLine $line): ReadLine => new ReadLine($line, $read->place),
                $page->lines,
                $lines,
            ),
            $page->older,
            $page->newer,
        );
    }

    public function getList(): string
    {
        return ArticleLists::HISTORY;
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
}
