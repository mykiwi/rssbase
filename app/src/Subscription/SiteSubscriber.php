<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\Exception\NoFeedFound;
use App\Feed\Feed;
use App\Feed\FeedAddress;
use App\Feed\FeedLocator;
use App\Security\AtProtoUser;
use App\Subscription\Exception\PrivateUnavailable;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Uid\Uuid;

/**
 * "Subscribe" of a line (SiteProposals::ofArticle()): the private subscription to a feed that the page of its article
 * announces, and its "Undo". A failure writes nothing and says why, with the messages of the form of "Subscriptions".
 */
final readonly class SiteSubscriber
{
    /**
     * The failures whose message offers to approve RssBase again, as "Subscriptions" does.
     */
    public const array ASK_APPROVAL = [self::WRITE_REFUSED, self::NEEDS_APPROVAL];

    private const string WRITE_REFUSED = 'subscriptions.error.write_refused';
    private const string NEEDS_APPROVAL = 'subscriptions.error.private_needs_approval';

    public function __construct(
        private FeedLocator $locator,
        private Subscriptions $subscriptions,
        private FollowedFeeds $followedFeeds,
        #[Target('feed_lookups')]
        private RateLimiterFactoryInterface $lookups,
        private RequestStack $requests,
    ) {}

    /**
     * Opens the feed, which may have changed since its page announced it, then follows it in private and brings the
     * index of the account up to date, which reads the feed.
     */
    public function subscribe(
        AtProtoUser $user,
        FeedAddress $address,
        Uuid $article,
    ): SiteSubscription|TranslatableMessage {
        if (!$this->lookups->create($user->did->value)->consume()->isAccepted()) {
            return new TranslatableMessage('subscriptions.error.too_many_lookups');
        }

        try {
            $feed = $this->locator->open($address);
        } catch (FeedTooLarge) {
            return new TranslatableMessage('subscriptions.error.too_large');
        } catch (FeedUnreachable) {
            return new TranslatableMessage('subscriptions.error.unreachable');
        } catch (NoFeedFound) {
            return new TranslatableMessage('subscriptions.error.no_feed');
        }

        $failure = $this->follow($feed);
        if (null !== $failure) {
            return $failure;
        }

        $this->followedFeeds->of($user->did);

        return SiteSubscription::of($feed, $article);
    }

    /**
     * "Undo": the account leaves the feed that the line just followed, in every place, and the index with it.
     *
     * @return ?TranslatableMessage why the account still follows the feed
     */
    public function undo(Did $did, SiteSubscription $subscribed): ?TranslatableMessage
    {
        $subscriptions = $this->followedFeeds->of($did);
        if (null === $subscriptions) {
            return new TranslatableMessage('subscriptions.error.not_changed');
        }

        $subscription = array_find(
            $subscriptions,
            static fn(Subscription $subscription): bool => $subscription->key() === $subscribed->key,
        );

        try {
            if (null !== $subscription) {
                $this->subscriptions->unsubscribe($subscription);
            }
        } catch (WriteRefused|SpaceRefused) {
            return new TranslatableMessage(self::WRITE_REFUSED);
        } catch (AccountNotFound|ProviderUnreachable) {
            return new TranslatableMessage('subscriptions.error.not_changed');
        }

        $this->followedFeeds->of($did);

        return null;
    }

    /**
     * @return ?TranslatableMessage why the subscription was not written
     */
    private function follow(Feed $feed): ?TranslatableMessage
    {
        try {
            $place = $this->subscriptions->subscribe($feed, Visibility::Private);
        } catch (PrivateUnavailable $exception) {
            return $this->privateUnavailable($exception, $feed);
        } catch (WriteRefused|SpaceRefused) {
            return new TranslatableMessage(self::WRITE_REFUSED);
        } catch (AccountNotFound|ProviderUnreachable) {
            return new TranslatableMessage('subscriptions.error.pds_unreachable');
        }

        return null === $place ? new TranslatableMessage('subscriptions.error.already_followed') : null;
    }

    /**
     * The provider serves spaces, but the session does not hold the access: the approval brings the user to the form
     * of "Subscriptions", filled with the feed.
     */
    private function privateUnavailable(PrivateUnavailable $exception, Feed $feed): TranslatableMessage
    {
        if (LibraryState::NotGranted !== $exception->state) {
            return new TranslatableMessage('subscriptions.error.private_unknown');
        }

        SubscriptionDraft::keep($this->requests->getSession(), $feed->address->value, Visibility::Private);

        return new TranslatableMessage(self::NEEDS_APPROVAL);
    }
}
