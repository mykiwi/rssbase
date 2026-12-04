<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Repo\RepoClient;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Repository\OpmlImportLineRepository;
use App\Repository\OpmlImportSummaryRepository;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\LibraryState;
use App\Subscription\Place;
use Psr\Clock\ClockInterface;

/**
 * Writes in the account the lines of its import that the worker opened, with the tokens of the session: the worker
 * has none. A feed that the account follows already, under the address that the opening found, is left as it is.
 */
final readonly class ImportWriter
{
    /**
     * The most that applyWrites accepts.
     */
    private const int BATCH = RepoClient::MAX_WRITES;

    /**
     * The lines ready at once below which a writing waits for more while the worker opens others: each writing reads
     * the subscriptions of the account first.
     */
    public const int ENOUGH = 50;

    public function __construct(
        private OpmlImportLineRepository $lines,
        private OpmlImportSummaryRepository $imports,
        private FollowedKeys $followedKeys,
        private ImportedSubscriptions $imported,
        private ClockInterface $clock,
    ) {}

    /**
     * Writes the lines that are ready, unless few are while the worker opens others.
     */
    public function writeEnough(Did $did): WriteOutcome
    {
        $ready = $this->lines->findReady($did, self::BATCH);

        return \count($ready) < self::ENOUGH && $this->lines->hasPending($did)
            ? WriteOutcome::Waiting
            : $this->writeReady($did, $ready);
    }

    /**
     * Writes the lines that are ready, as many as they are.
     */
    public function write(Did $did): WriteOutcome
    {
        return $this->writeReady($did, $this->lines->findReady($did, self::BATCH));
    }

    /**
     * @param list<ReadyLine> $ready
     */
    private function writeReady(Did $did, array $ready): WriteOutcome
    {
        try {
            if ([] !== $ready && !$this->writeLines($did, $ready)) {
                return WriteOutcome::Unreachable;
            }
        } catch (AccountNotFound|ProviderUnreachable) {
            return WriteOutcome::Unreachable;
        } catch (PrivateUnavailable $exception) {
            return LibraryState::NotGranted === $exception->state ? WriteOutcome::Refused : WriteOutcome::Unreachable;
        } catch (SpaceRefused|WriteRefused) {
            return WriteOutcome::Refused;
        }

        return $this->imports->finishIfDone($did, $this->clock->now()) ? WriteOutcome::Finished : WriteOutcome::Written;
    }

    /**
     * @param non-empty-list<ReadyLine> $ready
     *
     * @return bool false when a place kept only some of the lines, after a write whose answer did not come back
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws PrivateUnavailable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    private function writeLines(Did $did, array $ready): bool
    {
        $followed = $this->followedKeys->of($did);
        $new = [];
        $already = [];
        foreach ($ready as $line) {
            $key = $line->key();
            if (\array_key_exists($key, $followed)) {
                $already[] = $line->id;

                continue;
            }

            // Two addresses of the file may lead to one feed.
            $followed[$key] = true;
            $new[] = $line;
        }

        if ([] !== $already) {
            $this->lines->remove($already);
            $this->imports->countAlreadyFollowed($did, \count($already));
        }

        if ([] === $new) {
            return true;
        }

        $complete = true;
        foreach ($this->imported->byPlace($did, $new) as $place => $lines) {
            $place = Place::from($place);
            $written = $this->imported->write($did, $place, $lines);
            $this->lines->remove(array_map(static fn(ReadyLine $line): int => $line->id, $written));
            $this->imports->countWritten(
                $did,
                $place,
                \count($written),
                array_values(array_map(
                    static fn(ReadyLine $line): string => $line->key(),
                    array_filter($written, static fn(ReadyLine $line): bool => $line->failed),
                )),
            );
            $complete = $complete && \count($written) === \count($lines);
        }

        return $complete;
    }
}
