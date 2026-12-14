<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Feed\FailingFeed;
use App\Feed\Statistics\FeedStatistics as Statistics;
use App\Feed\Statistics\ReadingHistory;
use App\Repository\FeedReadingRepository;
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
 * The rhythm of a feed, its readings and its sections, under the address of its site on the first page of the feed:
 * the failure of its last reading, a summary, then "Statistics", folded, with the activity calendar, the history of
 * the readings and the tree of the sections. A child of ArticleList, whose actions do not render it again:
 * "Statistics" stays open. The feed comes back from the browser at each action, so the component shows nothing for a
 * feed that the account does not follow.
 */
#[AsLiveComponent]
final class FeedStatistics
{
    use DefaultActionTrait;

    /** The key of the feed. */
    #[LiveProp]
    public string $feed = '';

    /** The year whose grids show, null for the last 12 months: only showYear() sets it, among the years of the feed. */
    #[LiveProp]
    public ?int $year = null;

    /** Whether "Statistics" shows open: a render after the choice of a year keeps it open. */
    #[LiveProp]
    public bool $open = false;

    private ?Statistics $statistics = null;

    private ?ReadingHistory $readings = null;

    private ?bool $followed = null;

    private ?FailingFeed $failing = null;

    // One source for each part of the block, and the services of the account and of the time.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        private readonly FeedStatisticsRepository $repository,
        private readonly FeedReadingRepository $readingRepository,
        private readonly FollowedFeeds $followedFeeds,
        private readonly Security $security,
        private readonly ClockInterface $clock,
        private readonly LocaleSwitcher $locale,
    ) {}

    public function getStatistics(): ?Statistics
    {
        if (!$this->isFollowed()) {
            return null;
        }

        return $this->statistics ??= Statistics::of(
            $this->repository->days($this->feed),
            $this->repository->sections($this->feed),
            $this->clock->now(),
        );
    }

    public function getReadings(): ?ReadingHistory
    {
        if (!$this->isFollowed()) {
            return null;
        }

        return $this->readings ??= ReadingHistory::of(
            $this->readingRepository->days($this->feed),
            null !== $this->getFailing(),
            $this->clock->now(),
        );
    }

    public function getFailing(): ?FailingFeed
    {
        return $this->failing ??= $this->isFollowed() ? $this->readingRepository->findFailing($this->feed) : null;
    }

    public function canWrite(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser && $user->canWrite;
    }

    /**
     * Whether the account follows the new address that the search of the site of the feed found.
     */
    public function isSuggestionFollowed(): bool
    {
        $user = $this->security->getUser();
        $suggestion = $this->getFailing()?->suggestion;

        return (
            $user instanceof AtProtoUser
            && null !== $suggestion
            && null !== $this->followedFeeds->find($user->did, $suggestion->recordKey())
        );
    }

    /**
     * @return list<int> the years that the grids can show instead of the last 12 months, the most recent first: those
     *                   with articles or readings
     */
    public function getYears(): array
    {
        $years = array_values(array_unique([
            ...($this->getStatistics()?->years() ?? []),
            ...($this->getReadings()?->years() ?? []),
        ]));
        rsort($years);

        return $years;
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
        $this->year = \in_array($year, $this->getYears(), strict: true) ? $year : null;
    }

    private function isFollowed(): bool
    {
        if (null === $this->followed) {
            $user = $this->security->getUser();
            $this->followed =
                $user instanceof AtProtoUser && null !== $this->followedFeeds->find($user->did, $this->feed);
        }

        return $this->followed;
    }
}
