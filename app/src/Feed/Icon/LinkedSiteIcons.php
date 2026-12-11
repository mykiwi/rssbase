<?php

declare(strict_types=1);

namespace App\Feed\Icon;

use App\Article\ArticleTarget;
use App\Article\LinkedSite;
use App\Feed\Refresh\EntryRow;
use App\Repository\AccountFeedCategoryRepository;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Messenger\Monitor\Stamp\DisableMonitoringStamp;

/**
 * Asks for the icon of each other site than the site of the feed that the entries of a reading link to, and that
 * SiteIcons does not know: the sites of their addresses, and the sites of their targets when an account puts the feed
 * in the category "aggregator" (ArticleTarget). The lines of these articles name these sites with their icons.
 */
final readonly class LinkedSiteIcons
{
    public function __construct(
        private MessageBusInterface $bus,
        private SiteIcons $siteIcons,
        private AccountFeedCategoryRepository $categories,
    ) {}

    /**
     * @param string         $feedSite the site of the feed, else its address
     * @param list<EntryRow> $rows
     */
    public function find(int $feedId, string $feedSite, array $rows): void
    {
        $addresses = array_map(static fn(EntryRow $row): ?string => $row->entry->url, $rows);
        $targets = array_filter(array_map(static fn(EntryRow $row): ?string => $row->target, $rows));
        if ([] !== $targets && $this->categories->hasFeedIn($feedId, ArticleTarget::CATEGORY)) {
            $addresses = [...$addresses, ...$targets];
        }

        $asked = [];
        foreach ($addresses as $address) {
            $origin = LinkedSite::of($address, $feedSite)?->origin;
            if (null === $origin || ($asked[$origin] ?? false) || $this->siteIcons->knows($origin)) {
                continue;
            }

            $asked[$origin] = true;
            $this->bus->dispatch(new FindSiteIcon($origin), [new DisableMonitoringStamp()]);
        }
    }
}
