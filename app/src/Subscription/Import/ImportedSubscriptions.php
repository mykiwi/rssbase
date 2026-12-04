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
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function write(Did $did, Place $place, array $lines): void
    {
        $subscriptions = array_map(static fn(ReadyLine $line): Subscription => $line->subscriptionIn($place), $lines);
        $this->stores->of($place)->add($subscriptions);
        $this->index->addImported($did, $subscriptions, $this->clock->now());
    }
}
