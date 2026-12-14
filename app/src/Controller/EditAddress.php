<?php

declare(strict_types=1);

namespace App\Controller;

use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\Exception\NoFeedFound;
use App\Feed\Feed;
use App\Feed\FeedAddress;
use App\Feed\FeedLocator;
use App\Repository\AccountFeedRows;
use App\Security\AtProtoUser;
use App\Subscription\Edit;
use App\Subscription\Subscription;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The address of the screen "Edit": the feed of a new address is found as "Subscribe" finds it, with its limit of
 * lookups, its errors and its choice between the feeds of a site. An address of the same feed changes nothing. The
 * address of another feed that the account follows proposes to merge the two subscriptions, and the form sent again
 * with the key of that feed in "merge" merges them; a feed that only the index holds, in a library that the session
 * cannot read, is refused.
 */
final readonly class EditAddress
{
    public function __construct(
        private FeedLocator $locator,
        #[Target('feed_lookups')]
        private RateLimiterFactoryInterface $lookups,
        private Security $security,
        private EditForm $form,
        private AccountFeedRows $index,
    ) {}

    /**
     * @param list<Subscription> $subscriptions all the subscriptions of the account
     *
     * @return Edit|Response the changes, at the new address if any, or the page that answers instead
     */
    public function typed(Request $request, Subscription $subscription, array $subscriptions, Edit $edit): Edit|Response
    {
        $typed = trim($request->request->getString('address'));
        if ('' === $typed || $typed === $subscription->feed->value) {
            return $edit;
        }

        $refused = $this->refused($request, $subscription, $subscriptions);
        if (null !== $refused) {
            return $refused;
        }

        try {
            $located = $this->locator->locate($typed);
        } catch (FeedTooLarge|FeedUnreachable|NoFeedFound $exception) {
            return $this->form->render($subscription, $subscriptions, $request, self::lookupError($exception));
        }

        if (null === $located->feed) {
            return $this->form->choose($subscription, $typed, $located->candidates, $request);
        }

        return $this->at($request, $subscription, $subscriptions, $edit, $located->feed);
    }

    /**
     * The feed chosen among those of a site is opened again: the form could name any address.
     *
     * @param list<Subscription> $subscriptions all the subscriptions of the account
     */
    public function chosen(
        Request $request,
        Subscription $subscription,
        array $subscriptions,
        Edit $edit,
    ): Edit|Response {
        $refused = $this->refused($request, $subscription, $subscriptions);
        if (null !== $refused) {
            return $refused;
        }

        try {
            $feed = $this->locator->open(
                FeedAddress::tryFrom($request->request->getString('feed')) ?? throw new NoFeedFound(
                    'No feed was chosen.',
                ),
            );
        } catch (FeedTooLarge|FeedUnreachable|NoFeedFound $exception) {
            return $this->form->render($subscription, $subscriptions, $request, self::lookupError($exception));
        }

        return $this->at($request, $subscription, $subscriptions, $edit, $feed);
    }

    /**
     * @param list<Subscription> $subscriptions
     */
    private function at(
        Request $request,
        Subscription $subscription,
        array $subscriptions,
        Edit $edit,
        Feed $feed,
    ): Edit|Response {
        $key = $feed->address->recordKey();
        if ($key === $subscription->key()) {
            return $edit;
        }

        $followed = array_find($subscriptions, static fn(Subscription $other): bool => $other->key() === $key);
        if (null !== $followed) {
            // The form merges into the feed that its proposal named: another address gets a proposal of its own.
            return $request->request->getString('merge') === $key
                ? $edit->at($feed)->into($followed)
                : $this->form->merge($subscription, $subscriptions, $edit, $followed);
        }

        // The index holds the feeds of the library too, which a session without its access does not read: the
        // address of a feed followed in private must not go to the repository.
        $user = $this->security->getUser();
        $indexed = $user instanceof AtProtoUser ? $this->index->keysOf($user->did) : [];
        if (\in_array($key, $indexed, strict: true)) {
            return $this->form->render(
                $subscription,
                $subscriptions,
                $request,
                new TranslatableMessage('subscriptions.error.already_followed'),
            );
        }

        return $edit->at($feed);
    }

    /**
     * @param list<Subscription> $subscriptions
     *
     * @return ?Response the page that says why no site is opened: the account looked up too many addresses
     */
    private function refused(Request $request, Subscription $subscription, array $subscriptions): ?Response
    {
        $user = $this->security->getUser();
        if ($user instanceof AtProtoUser && $this->lookups->create($user->did->value)->consume()->isAccepted()) {
            return null;
        }

        return $this->form->render(
            $subscription,
            $subscriptions,
            $request,
            new TranslatableMessage('subscriptions.error.too_many_lookups'),
        );
    }

    private static function lookupError(FeedTooLarge|FeedUnreachable|NoFeedFound $exception): TranslatableMessage
    {
        return new TranslatableMessage(match ($exception::class) {
            FeedTooLarge::class => 'subscriptions.error.too_large',
            FeedUnreachable::class => 'subscriptions.error.unreachable',
            NoFeedFound::class => 'subscriptions.error.no_feed',
        });
    }
}
