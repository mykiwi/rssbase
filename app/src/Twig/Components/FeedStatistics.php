<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Feed\Statistics\FeedStatistics as Statistics;
use App\Repository\FeedStatisticsRepository;
use App\Security\AtProtoUser;
use App\Subscription\FollowedFeeds;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The rhythm of a feed and its sections, under the address of its site on the first page of the feed: a summary,
 * then "Statistics", folded, with the activity calendar and the tree of the sections. A child of ArticleList, whose
 * actions do not render it again: "Statistics" stays open. The feed comes back from the browser at each action, so
 * the component shows nothing for a feed that the account does not follow.
 */
#[AsLiveComponent]
final class FeedStatistics
{
    use DefaultActionTrait;

    /** The key of the feed. */
    #[LiveProp]
    public string $feed = '';

    /** The year whose calendar shows, null for the last 12 months: only showYear() sets it, among the years of the feed. */
    #[LiveProp]
    public ?int $year = null;

    /** Whether "Statistics" shows open: a render after the choice of a year keeps it open. */
    #[LiveProp]
    public bool $open = false;

    private ?Statistics $statistics = null;

    public function __construct(
        private readonly FeedStatisticsRepository $repository,
        private readonly FollowedFeeds $followedFeeds,
        private readonly Security $security,
        private readonly ClockInterface $clock,
        private readonly LocaleSwitcher $locale,
    ) {}

    public function getStatistics(): ?Statistics
    {
        $user = $this->security->getUser();
        if (!$user instanceof AtProtoUser || null === $this->followedFeeds->find($user->did, $this->feed)) {
            return null;
        }

        return $this->statistics ??= Statistics::of(
            $this->repository->days($this->feed),
            $this->repository->sections($this->feed),
            $this->clock->now(),
        );
    }

    public function getLocale(): string
    {
        return $this->locale->getLocale();
    }

    /**
     * @param ?int $year null for the last 12 months
     */
    #[LiveAction]
    public function showYear(#[LiveArg] ?int $year = null): void
    {
        $this->open = true;
        $this->year = \in_array($year, $this->getStatistics()?->years() ?? [], strict: true) ? $year : null;
    }
}
