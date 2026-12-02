<?php

declare(strict_types=1);

namespace App\EventListener;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\AtProto\Space\SpaceClient;
use App\Repository\AccountFeedRepository;
use App\Security\AtProtoUser;
use App\Subscription\LibraryAccess;
use App\Subscription\Place;
use App\Subscription\Store\SessionPds;
use App\Subscription\Store\Stores;
use App\Subscription\Subscription;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * At a login that grants the library, the private subscriptions that RssBase kept move to it, then leave RssBase. At a
 * login that does not grant it while the provider offered it, the feeds of the library leave the index of the account:
 * the user refused RssBase the access, and RssBase forgets what it read there. A provider that refused the permission
 * is not a refusal of the user. A failure waits for the next login, and the login goes on.
 */
final readonly class SpaceAccessOnLoginListener
{
    public const string MOVED = 'moved';

    public function __construct(
        private SessionPds $session,
        private Stores $stores,
        private AccountFeedRepository $index,
        private LibraryAccess $library,
        private LoggerInterface $logger,
    ) {}

    #[AsEventListener]
    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof AtProtoUser) {
            return;
        }

        if (!$this->session->grantsLibraryOf($user->did)) {
            if ($this->library->isMissing($user->did)) {
                $this->index->forgetPlace($user->did, Place::Space);
            }

            return;
        }

        try {
            if ($this->moveKept($user->did)) {
                $session = $event->getRequest()->getSession();
                if ($session instanceof FlashBagAwareSessionInterface) {
                    $session->getFlashBag()->add('subscriptions', self::MOVED);
                }
            }
        } catch (AccountNotFound|ProviderUnreachable|SpaceRefused|WriteRefused $exception) {
            $this->logger->warning('The private subscriptions that RssBase keeps did not move to the library.', [
                'did' => $user->did->value,
                'exception' => $exception,
            ]);
        }
    }

    /**
     * A subscription already in the library, from an earlier move that stopped half way, is not written again.
     *
     * @return bool whether RssBase kept subscriptions, which are now in the library
     */
    private function moveKept(Did $did): bool
    {
        $kept = $this->stores->of(Place::Local)->of($did);
        if ([] === $kept) {
            return false;
        }

        $library = $this->stores->of(Place::Space);
        $there = array_map(static fn(Subscription $subscription): string => $subscription->key(), $library->of($did));
        $missing = array_values(array_filter(
            $kept,
            static fn(Subscription $subscription): bool => !\in_array($subscription->key(), $there, strict: true),
        ));

        foreach (array_chunk($missing, SpaceClient::MAX_WRITES) as $batch) {
            $library->add(array_map(static fn(Subscription $subscription): Subscription => $subscription->in(
                Place::Space,
            ), $batch));
        }

        $this->stores->of(Place::Local)->remove(array_map(
            static fn(Subscription $subscription): string => $subscription->key(),
            $kept,
        ));

        return true;
    }
}
