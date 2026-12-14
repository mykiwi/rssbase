<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Repository\FollowedFeedCounts;
use App\Repository\ReceivedArticles;
use App\Repository\SilentFeeds;
use App\Repository\UnreadArticleRepository;
use App\Security\AtProtoUser;
use App\Subscription\Subscriptions;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * The line of totals above the feeds of "Subscriptions": the feeds of the account, public and private, the failing and
 * the silent ones, its unread articles and those that it received in the last 30 days, then "Overview", folded
 * (FeedsOverview). Nothing for an account without feeds, which the list invites to subscribe. Rendered once with the
 * page, after the list has brought the index of the feeds up to date: the actions of the list do not render it again.
 * The feeds count in the places that the list reads, as a session may not read the library; the articles count as
 * "Articles" lists them, in every place of the index.
 */
#[AsTwigComponent]
final readonly class SubscriptionTotals
{
    /** The period of the articles received. */
    public const int DAYS = 30;

    // One source for each number of the line, the account, the time, and the places that the list reads.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        private Security $security,
        private FollowedFeedCounts $feeds,
        private SilentFeeds $silent,
        private UnreadArticleRepository $unread,
        private ReceivedArticles $received,
        private ClockInterface $clock,
        private Subscriptions $subscriptions,
    ) {}

    /**
     * @return array{public: int, private: int, failing: int}
     */
    public function getFeeds(): array
    {
        $user = $this->security->getUser();

        return (
            $user instanceof AtProtoUser
                ? $this->feeds->of($user->did, $this->subscriptions->readablePlaces($user->did))
                : ['public' => 0, 'private' => 0, 'failing' => 0]
        );
    }

    public function getSilent(): int
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser
            ? \count($this->silent->of($user->did, $this->subscriptions->readablePlaces($user->did)))
            : 0;
    }

    /**
     * The count of "Articles" in the header, up to its cap.
     */
    public function getUnread(): int
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser ? $this->unread->countOf($user->did, UnreadCount::CAP) : 0;
    }

    public function getReceived(): int
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser
            ? $this->received->countOf($user->did, $this->clock->now()->modify(\sprintf('-%d days', self::DAYS)))
            : 0;
    }
}
