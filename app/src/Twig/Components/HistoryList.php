<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\HistoryCursor;
use App\Article\HistoryPage;
use App\AtProto\Identity\Did;
use App\Repository\ReadArticleRepository;
use App\Security\AtProtoUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A page of the history of the signed-in account, the last read first, whose lines go on the shelves of the account.
 */
#[AsLiveComponent]
final class HistoryList
{
    use DefaultActionTrait;
    use ShelvesArticles;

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
        $did = $this->did();
        if (null === $did) {
            return new HistoryPage([], older: null, newer: null);
        }

        $after = HistoryCursor::tryFrom($this->after);
        if (null !== $after) {
            return HistoryPage::newerThan($this->read->findLines($did, before: null, after: $after), $after);
        }

        $before = HistoryCursor::tryFrom($this->before);

        return HistoryPage::olderThan($this->read->findLines($did, $before, after: null), $before);
    }

    private function did(): ?Did
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser ? $user->did : null;
    }
}
