<?php

declare(strict_types=1);

namespace App\Metrics;

use App\Feed\Refresh\RefreshDueFeedsHandler;
use App\Repository\AccountRepository;
use App\Repository\FeedRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Gives Sentry the state of RssBase:
 * - "account.count": the accounts that signed in once;
 * - "account.connected": the accounts seen in the last hour;
 * - "feed.count", by "state": the feeds that RssBase reads, by the result of their last reading.
 */
#[AsMessageHandler]
final readonly class RecordGaugesHandler
{
    public function __construct(
        private AccountRepository $accounts,
        private FeedRepository $feeds,
        private ClockInterface $clock,
    ) {}

    public function __invoke(RecordGauges $beat): void
    {
        $now = $this->clock->now();
        $metrics = \Sentry\traceMetrics();

        $readerSince = $now->modify(\sprintf('-%d days', RefreshDueFeedsHandler::ABSENCE_DAYS));

        $accounts = $this->accounts->countSignedInAndSeen($now, $readerSince);
        $metrics->gauge('account.count', value: $accounts['signedIn']);
        $metrics->gauge('account.connected', value: $accounts['seenLastHour']);

        foreach ($this->feeds->countReadByState($readerSince) as $state => $count) {
            $metrics->gauge('feed.count', value: $count, attributes: ['state' => $state]);
        }
    }
}
