<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Repository\AccountFeedRows;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\LibraryAccess;
use App\Subscription\Place;
use App\Subscription\Store\Stores;
use App\Subscription\Subscription;
use Psr\Clock\ClockInterface;

/**
 * The subscriptions of an import, written where the form of "Subscriptions" would write them, then put in the index
 * of the account without unread articles: their first reading came before them.
 */
final readonly class ImportedSubscriptions
{
    public function __construct(
        private Stores $stores,
        private LibraryAccess $library,
        private AccountFeedRows $index,
        private ClockInterface $clock,
    ) {}

    /**
     * @param non-empty-list<ReadyLine> $lines
     *
     * @return array<string, non-empty-list<ReadyLine>> by the value of their place
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws PrivateUnavailable
     */
    public function byPlace(Did $did, array $lines): array
    {
        $private = null;
        $byPlace = [];
        foreach ($lines as $line) {
            $place = ImportChoice::Private === $line->choice
                ? ($private ??= $this->library->privatePlaceOf($did))
                : Place::Repository;
            $byPlace[$place->value][] = $line;
        }

        return $byPlace;
    }

    /**
     * @param non-empty-list<ReadyLine> $lines
     *
     * @return list<ReadyLine> the lines whose subscription the place holds now: all of them, or, when the answer of
     *                         the write did not come back, those that the place kept all the same
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable when the place kept none of them, or did not answer when read again
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function write(Did $did, Place $place, array $lines): array
    {
        $store = $this->stores->of($place);
        try {
            $store->add(self::subscriptionsOf($lines, $place));
        } catch (ProviderUnreachable $exception) {
            // The PDS may have applied the writes before the answer was lost, as Subscriptions::subscribe() checks.
            $kept = array_fill_keys(array_map(
                static fn(Subscription $subscription): string => $subscription->key(),
                $store->of($did),
            ), value: true);
            $lines = array_values(array_filter($lines, static fn(ReadyLine $line): bool => \array_key_exists(
                $line->key(),
                $kept,
            )));
            if ([] === $lines) {
                throw $exception;
            }
        }

        $this->index->addImported($did, self::subscriptionsOf($lines, $place), $this->clock->now());

        return $lines;
    }

    /**
     * @param non-empty-list<ReadyLine> $lines
     *
     * @return non-empty-list<Subscription>
     */
    private static function subscriptionsOf(array $lines, Place $place): array
    {
        return array_map(static fn(ReadyLine $line): Subscription => $line->subscriptionIn($place), $lines);
    }
}
