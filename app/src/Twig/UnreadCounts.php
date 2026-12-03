<?php

declare(strict_types=1);

namespace App\Twig;

use App\Repository\UnreadArticleRepository;
use App\Security\AtProtoUser;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

final readonly class UnreadCounts
{
    public function __construct(
        private UnreadArticleRepository $unread,
        private Security $security,
    ) {}

    /**
     * @return array<string, int> the unread articles of each feed of the signed-in account, by the key of the feed
     */
    #[AsTwigFunction('unread_counts')]
    public function byFeed(): array
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser ? $this->unread->countByFeed($user->did) : [];
    }
}
