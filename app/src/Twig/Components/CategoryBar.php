<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Repository\AccountFeedCategoryRepository;
use App\Security\AtProtoUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The categories of the account under the title of "Articles" and of the list of a category, each with its unread
 * articles. It counts again when a component marks articles (UnreadCount::CHANGED), which may change their order.
 */
#[AsLiveComponent]
final class CategoryBar
{
    use DefaultActionTrait;

    /** The folded name of the category whose list shows, null for "Articles". */
    #[LiveProp]
    public ?string $current = null;

    public function __construct(
        private readonly AccountFeedCategoryRepository $categories,
        private readonly Security $security,
    ) {}

    /**
     * @return list<array{name: string, folded: string, unread: int}> the most unread articles first, then in
     *                                                                alphabetical order
     */
    public function getCategories(): array
    {
        $user = $this->security->getUser();
        if (!$user instanceof AtProtoUser) {
            return [];
        }

        $categories = $this->categories->countUnread($user->did);
        $collator = new \Collator('root');
        usort($categories, static fn(array $a, array $b): int => (int) $collator->compare($a['name'], $b['name']));
        // Stable: the categories of as many unread articles stay in alphabetical order.
        usort($categories, static fn(array $a, array $b): int => $b['unread'] <=> $a['unread']);

        return $categories;
    }

    #[LiveListener(UnreadCount::CHANGED)]
    public function recount(): void
    {
        // The listener renders the component again, which counts again.
    }
}
