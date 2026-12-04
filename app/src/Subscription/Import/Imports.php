<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\Repository\OpmlImportLineRepository;
use App\Repository\OpmlImportRepository;
use App\Subscription\Subscription;
use App\Subscription\Subscriptions;
use Psr\Clock\ClockInterface;

/**
 * The import of an OPML file by an account: the review of its new feeds, then their start. Nothing reaches the account
 * before the user validates the review.
 */
final readonly class Imports
{
    public function __construct(
        private OpmlImportRepository $imports,
        private OpmlImportLineRepository $lines,
        private Subscriptions $subscriptions,
        private ImportQueue $queue,
        private ClockInterface $clock,
    ) {}

    public function stateOf(Did $did): ?ImportState
    {
        return $this->imports->stateOf($did);
    }

    /**
     * Keeps the feeds of the file that the account does not follow, under any form of their address, for the review.
     * It replaces a previous review or the summary of the previous import.
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     */
    public function deposit(Did $did, string $content): Deposit
    {
        if (ImportState::Running === $this->imports->stateOf($did)) {
            return Deposit::Running;
        }

        $file = OpmlFile::read($content);
        if (null === $file) {
            return Deposit::NotOpml;
        }

        if ([] === $file->feeds) {
            return Deposit::NoFeed;
        }

        $followed = array_flip(array_map(
            static fn(Subscription $subscription): string => $subscription->key(),
            $this->subscriptions->of($did)->subscriptions,
        ));
        $feeds = array_values(array_filter(
            $file->feeds,
            static fn(OpmlFeed $feed): bool => !\array_key_exists($feed->address->recordKey(), $followed),
        ));
        if ([] === $feeds) {
            return Deposit::AllFollowed;
        }

        $this->imports->review($did, $feeds, $file->invalid, $this->clock->now());

        return Deposit::Reviewed;
    }

    public function review(Did $did): ?ImportReview
    {
        $lines = $this->lines->findReview($did);

        return [] === $lines
            ? null
            : new ImportReview(ReviewFolder::of($lines), \count($lines), $this->imports->invalidLinesOf($did));
    }

    /**
     * @param array<int, ImportChoice> $choices by line
     */
    public function choose(Did $did, array $choices): void
    {
        $this->lines->choose($did, $choices);
    }

    /**
     * Whether the review holds a private feed: its validation needs the library of the account, or RssBase.
     */
    public function needsLibrary(Did $did): bool
    {
        return $this->lines->reviewHasPrivate($did);
    }

    /**
     * Sends the lines of the review to the worker, but the ignored ones.
     */
    public function start(Did $did): void
    {
        $this->queue->send($this->imports->start($did, $this->clock->now()), $did);
    }
}
