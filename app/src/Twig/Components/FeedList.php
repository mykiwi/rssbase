<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Feed\FailingFeed;
use App\Feed\SilentFeed;
use App\Mercure\AccountListener;
use App\Mercure\Listening;
use App\Repository\SilentFeeds;
use App\Security\AtProtoUser;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\FollowedFeeds;
use App\Subscription\LibraryState;
use App\Subscription\Place;
use App\Subscription\RemovedFeed;
use App\Subscription\Subscription;
use App\Subscription\Subscriptions;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\Metadata\UrlMapping;

/**
 * The feeds of the signed-in account, read in its repository, its library and RssBase at each render, which also
 * brings the index of its feeds up to date (App\Subscription\FollowedFeeds): "Unsubscribe" removes a line, "Undo"
 * puts it back at its place, and each line changes its visibility (ChangesVisibility). While the feeds of the account
 * are read, the list listens on the Mercure hub and reads itself again.
 */
// Its parts, the feeds, the failing and the silent ones and the listening, then the actions of its lines.
// @mago-expect lint:too-many-methods
#[AsLiveComponent]
final class FeedList
{
    use ChangesVisibility;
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

    /** The folded name of the category that the list keeps, from the address of the page. */
    #[LiveProp(url: true)]
    public ?string $category = null;

    /** Whether the list keeps the feeds without a category, from the address of the page. */
    #[LiveProp(url: true)]
    public bool $uncategorized = false;

    /** Whether the list keeps the feeds whose last reading failed, from the parameter "failing" of the address. */
    #[LiveProp(url: new UrlMapping(as: 'failing'))]
    public bool $failingOnly = false;

    /** Whether the list keeps the silent feeds, from the parameter "silent" of the address. */
    #[LiveProp(url: new UrlMapping(as: 'silent'))]
    public bool $silentOnly = false;

    public function __construct(
        private readonly Subscriptions $subscriptions,
        private readonly FollowedFeeds $followedFeeds,
        private readonly SilentFeeds $silentFeeds,
        private readonly Security $security,
        private readonly AccountListener $listener,
    ) {}

    /**
     * @return ?Listening null when the page does not listen: no reading of the feeds of the account is under way
     */
    public function getListening(): ?Listening
    {
        return $this->listener->current();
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

    /**
     * The feeds of the account that answer but publish no more, after the render has read its subscriptions.
     *
     * @return array<string, SilentFeed> by the key of the feed
     */
    public function getSilent(): array
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser ? $this->silentFeeds->of($user->did, Place::cases()) : [];
    }

    public function canWrite(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser && $user->canWrite;
    }

    #[LiveAction]
    public function unsubscribe(#[LiveArg] string $key): void
    {
        $this->change($key, function (Subscription $subscription): void {
            $this->subscriptions->unsubscribe($subscription);
            $this->removed = RemovedFeed::of($subscription);
        });
    }

    #[LiveAction]
    public function restore(): void
    {
        $this->error = null;
        $this->notice = null;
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
     * @param \Closure(Subscription): void $change a write of the subscription that the account of the session follows
     *                                          under this key
     */
    private function change(string $key, \Closure $change): void
    {
        $this->error = null;
        $this->notice = null;
        $this->confirming = null;
        $subscription = array_find(
            $this->canWrite() ? $this->getSubscriptions() ?? [] : [],
            static fn(Subscription $subscription): bool => $subscription->key() === $key,
        );

        if (null !== $subscription) {
            $this->write(static fn() => $change($subscription));
        }
    }

    /**
     * @param \Closure(): void $change a write of the subscription, which throws when its place does not apply it
     */
    private function write(\Closure $change): void
    {
        try {
            $change();
        } catch (PrivateUnavailable $exception) {
            // The library is missing: the list already offers to approve RssBase again.
            $this->error = new TranslatableMessage(
                LibraryState::NotGranted === $exception->state
                    ? 'subscriptions.error.private_needs_approval'
                    : 'subscriptions.error.private_unknown',
            )->getMessage();
        } catch (WriteRefused|SpaceRefused) {
            $this->error = new TranslatableMessage(self::WRITE_REFUSED)->getMessage();
        } catch (AccountNotFound|ProviderUnreachable) {
            $this->error = new TranslatableMessage('subscriptions.error.not_changed')->getMessage();
        }
    }
}
