<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Repository\ReceivedArticles;
use App\Security\AtProtoUser;
use App\Subscription\ReceivedFeed;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * "Overview" of "Subscriptions": the feeds that brought the account the most articles in the last 30 days, with those
 * that it read. The page renders it lazily, in its folded block: its query runs once the block opens.
 */
#[AsLiveComponent]
final class FeedsOverview
{
    use DefaultActionTrait;

    public const int LIMIT = 10;

    public function __construct(
        private readonly Security $security,
        private readonly ReceivedArticles $received,
        private readonly ClockInterface $clock,
    ) {}

    /**
     * @return list<ReceivedFeed> the most received first
     */
    public function getFeeds(): array
    {
        $user = $this->security->getUser();

        return (
            $user instanceof AtProtoUser
                ? $this->received->topFeeds(
                    $user->did,
                    $this->clock->now()->modify(\sprintf('-%d days', SubscriptionTotals::DAYS)),
                    self::LIMIT,
                )
                : []
        );
    }
}
