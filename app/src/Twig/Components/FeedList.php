<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\Security\AtProtoUser;
use App\Subscription\Import\PendingImport;
use App\Subscription\RemovedFeed;
use App\Subscription\Subscription;
use App\Subscription\Subscriptions;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The feeds of the signed-in account, read in its repository at each render: "Unsubscribe" removes a line, and
 * "Undo" puts it back at its place. After a login that started an import, the list listens for its end on the
 * Mercure hub and reads itself again.
 */
#[AsLiveComponent]
final class FeedList
{
    use DefaultActionTrait;

    /** The feed just unsubscribed from, which "Undo" writes again: Live signs the props it does not write. */
    #[LiveProp]
    public ?RemovedFeed $removed = null;

    /** The translation key of why the last action failed. */
    #[LiveProp]
    public ?string $error = null;

    /** The topic of the import that the login started, while the page listens for its end. */
    #[LiveProp]
    public ?string $importTopic = null;

    public function __construct(
        private readonly Subscriptions $subscriptions,
        private readonly Security $security,
        private readonly RequestStack $requests,
    ) {}

    public function mount(): void
    {
        $user = $this->security->getUser();

        if ($user instanceof AtProtoUser && PendingImport::isPending($this->requests->getSession(), time())) {
            $this->importTopic = PendingImport::topicOf($user->did);
        }
    }

    /**
     * @return ?list<Subscription> null when the PDS of the account does not answer
     */
    public function getSubscriptions(): ?array
    {
        $user = $this->security->getUser();

        try {
            return $user instanceof AtProtoUser ? $this->subscriptions->of($user->did) : [];
        } catch (AccountNotFound|ProviderUnreachable) {
            return null;
        }
    }

    public function canWrite(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser && $user->canWrite;
    }

    /**
     * The subscriber token of the page expires with the window of the import.
     */
    public function getImportTokenExpiry(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(\sprintf('+%d seconds', PendingImport::WINDOW));
    }

    #[LiveAction]
    public function unsubscribe(#[LiveArg] string $key): void
    {
        $this->error = null;
        $subscription = array_find(
            $this->canWrite() ? $this->getSubscriptions() ?? [] : [],
            static fn(Subscription $subscription): bool => $subscription->key() === $key,
        );

        if (null === $subscription) {
            return;
        }

        try {
            $this->subscriptions->unsubscribe($subscription);
            $this->removed = RemovedFeed::of($subscription);
        } catch (WriteRefused) {
            $this->error = new TranslatableMessage('feeds.error.write_refused')->getMessage();
        } catch (AccountNotFound|ProviderUnreachable) {
            $this->error = new TranslatableMessage('feeds.error.not_changed')->getMessage();
        }
    }

    #[LiveAction]
    public function restore(): void
    {
        $this->error = null;
        $subscription = $this->removed?->subscription();

        if (null === $subscription || !$this->canWrite()) {
            return;
        }

        try {
            $this->subscriptions->restore($subscription);
            $this->removed = null;
        } catch (WriteRefused) {
            $this->error = new TranslatableMessage('feeds.error.write_refused')->getMessage();
        } catch (AccountNotFound|ProviderUnreachable) {
            $this->error = new TranslatableMessage('feeds.error.not_changed')->getMessage();
        }
    }

    /**
     * The delay of "Undo" passed: the unsubscription is final.
     */
    #[LiveAction]
    public function forget(): void
    {
        $this->removed = null;
    }
}
