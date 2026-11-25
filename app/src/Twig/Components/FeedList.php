<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\Feed\FailingFeed;
use App\Security\AtProtoUser;
use App\Subscription\FollowedFeeds;
use App\Subscription\Import\PendingImport;
use App\Subscription\RemovedFeed;
use App\Subscription\Subscription;
use App\Subscription\Subscriptions;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The feeds of the signed-in account, read in its repository at each render, which also brings the index of its
 * feeds up to date (App\Subscription\FollowedFeeds): "Unsubscribe" removes a line, and
 * "Undo" puts it back at its place. After a login that started an import, the list listens for its end on the
 * Mercure hub and reads itself again.
 */
#[AsLiveComponent]
final class FeedList
{
    use DefaultActionTrait;

    /**
     * The PDS refused the last action: the list offers to approve RssBase again, as "Subscriptions" does.
     */
    public const string WRITE_REFUSED = 'subscriptions.error.write_refused';

    /** The feed just unsubscribed from, which "Undo" writes again: Live signs the props it does not write. */
    #[LiveProp]
    public ?RemovedFeed $removed = null;

    /** The translation key of why the last action failed. */
    #[LiveProp]
    public ?string $error = null;

    /** The topic of the import that the login started, while the page listens for its end. */
    #[LiveProp]
    public ?string $importTopic = null;

    /**
     * When the page stops listening, as a Unix timestamp: the end of the window of the import. Each render sets the
     * cookie of the hub again, and its token keeps this expiry.
     */
    #[LiveProp]
    public ?int $importEndsAt = null;

    public function __construct(
        private readonly Subscriptions $subscriptions,
        private readonly FollowedFeeds $followedFeeds,
        private readonly Security $security,
        private readonly RequestStack $requests,
        private readonly ClockInterface $clock,
    ) {}

    public function mount(): void
    {
        $user = $this->security->getUser();
        $endsAt = PendingImport::endOf($this->requests->getSession(), $this->clock->now()->getTimestamp());

        if ($user instanceof AtProtoUser && null !== $endsAt) {
            $this->importTopic = PendingImport::topicOf($user->did);
            $this->importEndsAt = $endsAt;
        }
    }

    /**
     * @return ?list<Subscription> null when the PDS of the account does not answer
     */
    public function getSubscriptions(): ?array
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser ? $this->followedFeeds->of($user->did) : [];
    }

    /**
     * The feeds of the account that do not answer, after the render has read its subscriptions.
     *
     * @return array<string, FailingFeed> by the key of the feed
     */
    public function getFailing(): array
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser ? $this->followedFeeds->failing($user->did) : [];
    }

    public function canWrite(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser && $user->canWrite;
    }

    /**
     * @return ?\DateTimeImmutable when the subscriber token of the page expires, at the end of the window of the
     *                             import, or null when the page does not listen
     */
    public function getImportTokenExpiry(): ?\DateTimeImmutable
    {
        $endsAt = $this->importEndsAt ?? 0;

        return null === $this->importTopic || $endsAt <= $this->clock->now()->getTimestamp()
            ? null
            : new \DateTimeImmutable()->setTimestamp($endsAt);
    }

    #[LiveAction]
    public function unsubscribe(#[LiveArg] string $key): void
    {
        $this->error = null;
        $subscription = array_find(
            $this->canWrite() ? $this->getSubscriptions() ?? [] : [],
            static fn(Subscription $subscription): bool => $subscription->key() === $key,
        );

        if (null !== $subscription) {
            $this->write(function () use ($subscription): void {
                $this->subscriptions->unsubscribe($subscription);
                $this->removed = RemovedFeed::of($subscription);
            });
        }
    }

    #[LiveAction]
    public function restore(): void
    {
        $this->error = null;
        $subscription = $this->removed?->subscription();

        if (null !== $subscription && $this->canWrite()) {
            $this->write(function () use ($subscription): void {
                $this->subscriptions->restore($subscription);
                $this->removed = null;
            });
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

    /**
     * @param \Closure(): void $change a write in the repository, which throws when the PDS does not apply it
     */
    private function write(\Closure $change): void
    {
        try {
            $change();
        } catch (WriteRefused) {
            $this->error = new TranslatableMessage(self::WRITE_REFUSED)->getMessage();
        } catch (AccountNotFound|ProviderUnreachable) {
            $this->error = new TranslatableMessage('subscriptions.error.not_changed')->getMessage();
        }
    }
}
