<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\Store\SessionPds;
use App\Subscription\Store\Stores;
use Psr\Log\LoggerInterface;

/**
 * Moves a subscription between its public place and a private one, for the account of the session. Two places are
 * never written at once: the new copy is written first, then the old one is deleted, so that a stop between the two
 * leaves two copies rather than none. A copy that a second device deletes meanwhile could still leave none: after each
 * deletion, the copy that should remain is read again, and the deleted one is written back when it is gone. Whatever
 * the order of the writes of two devices, the last deletion sees what the other one did.
 */
final readonly class VisibilityChange
{
    public function __construct(
        private Stores $stores,
        private SessionPds $session,
        private LibraryAccess $library,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return Place where the subscription lives now
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws PrivateUnavailable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function makePrivate(Subscription $subscription): Place
    {
        $did = $this->session->did() ?? throw new WriteRefused('The session holds no tokens.');
        $target = $this->library->privatePlaceOf($did);

        $this->write($subscription, $target);
        $this->move($subscription, from: Place::Repository, to: $target);

        return $target;
    }

    /**
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function makePublic(Subscription $subscription): void
    {
        $subscription = self::published($subscription);
        $this->write($subscription, Place::Repository);

        foreach ([Place::Space, Place::Local] as $place) {
            if ([] === $subscription->copies->keysIn($place)) {
                continue;
            }

            $this->move($subscription, from: $place, to: Place::Repository);
        }
    }

    /**
     * Deletes the public copies of a private subscription: the user wanted the feed private, or a change of
     * visibility stopped half way.
     *
     * @return Subscription the subscription with the copies that remain
     *
     * @throws AccountNotFound
     * @throws ProviderUnreachable
     * @throws SpaceRefused
     * @throws WriteRefused
     */
    public function repair(Subscription $subscription): Subscription
    {
        $place = $subscription->copies->place();

        return $place->isPrivate() && $this->move($subscription, from: Place::Repository, to: $place)
            ? $subscription->without(Place::Repository)
            : $subscription;
    }

    /**
     * Repairs the subscriptions of an account as a visit reads them, when it is the account of the session: those of
     * another account stay as they are. A repair that fails waits for the next visit: the list shows the subscription
     * once, private, in the meantime.
     *
     * @param list<Subscription> $subscriptions
     *
     * @return list<Subscription> the subscriptions with the copies that remain
     */
    public function repairAll(Did $did, array $subscriptions): array
    {
        if (true !== $this->session->did()?->equals($did)) {
            return $subscriptions;
        }

        return array_map(function (Subscription $subscription): Subscription {
            try {
                return $this->repair($subscription);
            } catch (AccountNotFound|ProviderUnreachable|SpaceRefused|WriteRefused $exception) {
                $this->logger->warning('A public copy of a private subscription stays.', [
                    'did' => $this->session->did()?->value,
                    'exception' => $exception,
                ]);

                return $subscription;
            }
        }, $subscriptions);
    }

    /**
     * The subscription as its public record holds it: the fields of another client that a private record holds stay
     * out of it, as RssBase cannot show what they say before it publishes them.
     */
    public static function published(Subscription $subscription): Subscription
    {
        return $subscription->copies->place()->isPrivate()
            ? new Subscription(
                $subscription->feed,
                $subscription->title,
                $subscription->siteUrl,
                $subscription->createdAt,
                $subscription->copies,
                $subscription->customTitle,
                $subscription->categories,
            )
            : $subscription;
    }

    /**
     * Writes the copy unless it is there already, as after a write whose answer did not come.
     */
    private function write(Subscription $subscription, Place $place): void
    {
        $store = $this->stores->of($place);
        // A copy that a change stopped half way left there takes the title and the categories of this one.
        if ([$subscription->key()] === $subscription->copies->keysIn($place)) {
            $store->replace([$subscription->in($place)]);

            return;
        }

        if ([] !== $subscription->copies->keysIn($place) || $store->has($subscription->key())) {
            return;
        }

        $store->add([$subscription->in($place)]);
    }

    /**
     * Deletes the copies in one place, then writes them back when the copy in the other place is gone.
     *
     * @return bool true when the copies in the first place are gone, false when it had none or they were written back
     */
    private function move(Subscription $subscription, Place $from, Place $to): bool
    {
        $keys = $subscription->copies->keysIn($from);
        if ([] === $keys) {
            return false;
        }

        $this->stores->of($from)->remove($keys);

        if (!$this->stores->of($to)->has($subscription->key())) {
            $this->stores->of($from)->add([$subscription->in($from)]);

            return false;
        }

        return true;
    }
}
