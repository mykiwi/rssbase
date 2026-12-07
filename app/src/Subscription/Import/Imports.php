<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\Repository\OpmlImportRepository;
use App\Repository\OpmlReviewRepository;
use Psr\Clock\ClockInterface;

/**
 * The import of an OPML file by an account: the review of its new feeds, then their start. Nothing reaches the account
 * before the user validates the review.
 */
final readonly class Imports
{
    /**
     * The review sends one field per feed, and the server takes 12,000 (max_input_vars in the Caddyfile): beyond, PHP
     * drops the choices that do not fit.
     */
    private const int MAX_FEEDS = 10_000;

    public function __construct(
        private OpmlImportRepository $imports,
        private OpmlReviewRepository $lines,
        private FollowedKeys $followed,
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

        $followed = $this->followed->of($did);
        $feeds = array_values(array_filter(
            $file->feeds,
            static fn(OpmlFeed $feed): bool => !\array_key_exists($feed->address->recordKey(), $followed),
        ));
        if ([] === $feeds) {
            if (!array_any($file->feeds, static fn(OpmlFeed $feed): bool => [] !== $feed->folders)) {
                return Deposit::AllFollowed;
            }

            // A file imported before RssBase kept the folders: sent again, it proposes them.
            $this->imports->foldersOnly($did, $file->feeds, $this->clock->now());

            return Deposit::FoldersOnly;
        }

        if (\count($feeds) > self::MAX_FEEDS) {
            return Deposit::TooMany;
        }

        $this->imports->review($did, $feeds, $file->invalid, $this->clock->now(), $file->feeds);

        return Deposit::Reviewed;
    }

    public function review(Did $did): ?ImportReview
    {
        $import = $this->lines->reviewOf($did);
        $lines = $this->lines->findReview($did);

        return null === $import || [] === $lines
            ? null
            : new ImportReview($import, ReviewFolder::of($lines), \count($lines), $this->imports->invalidLinesOf($did));
    }

    /**
     * Keeps the choices of the review, when they are those of the review that the account sees now, for every one of
     * its lines: a review that another tab replaced, or choices that the server dropped, would start feeds in public
     * that the user did not see.
     *
     * @param array<int, ImportChoice> $choices by line
     *
     * @return bool false when nothing may start
     */
    public function choose(Did $did, int $import, array $choices): bool
    {
        $lines = $this->lines->countReview($did, $import);

        return 0 !== $lines && \count($choices) === $lines && $this->lines->choose($did, $import, $choices) === $lines;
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
        $this->queue->send($this->imports->start($did, $this->clock->now(), ImportQueue::IN_FLIGHT), $did);
    }
}
