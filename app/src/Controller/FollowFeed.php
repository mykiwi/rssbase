<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Feed\Feed;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\LibraryState;
use App\Subscription\Place;
use App\Subscription\PrivateNotice;
use App\Subscription\SubscriptionDraft;
use App\Subscription\Subscriptions;
use App\Subscription\Visibility;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Subscribes the account of the session to a feed that the form found, and answers: back to "Subscriptions", or to the
 * list of articles that "Choose a feed" came from, or the page again with what the user typed and chose and the
 * reason.
 */
final readonly class FollowFeed
{
    public function __construct(
        private Subscriptions $subscriptions,
        private SubscriptionsPage $page,
        private UrlGeneratorInterface $urls,
    ) {}

    /**
     * @param ?string $back the address of the list of articles to go back to (App\Article\ListPaths), else
     *                      "Subscriptions"
     */
    public function __invoke(
        Request $request,
        Feed $feed,
        string $typed,
        Visibility $visibility,
        ?string $back = null,
    ): Response {
        $private = Visibility::Private === $visibility;

        try {
            $place = $this->subscriptions->subscribe($feed, $visibility);
        } catch (PrivateUnavailable $exception) {
            return $this->privateUnavailable($request, $exception, $typed);
        } catch (WriteRefused|SpaceRefused) {
            return $this->page->render(
                $typed,
                new TranslatableMessage('subscriptions.error.write_refused'),
                Response::HTTP_FORBIDDEN,
                askApproval: true,
                private: $private,
            );
        } catch (AccountNotFound|ProviderUnreachable) {
            return $this->page->render(
                $typed,
                new TranslatableMessage('subscriptions.error.pds_unreachable'),
                private: $private,
            );
        }

        if (null === $place) {
            return $this->page->render(
                $typed,
                new TranslatableMessage('subscriptions.error.already_followed'),
                private: $private,
            );
        }

        $session = $request->getSession();
        if (Place::Local === $place && $session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add(PrivateNotice::FLASH, PrivateNotice::KEPT_LOCALLY);
        }

        return new RedirectResponse($back ?? $this->urls->generate('subscriptions'), Response::HTTP_SEE_OTHER);
    }

    /**
     * The provider serves spaces, but the session does not hold the access: the approval brings the user back to the
     * form, filled again. A provider that did not answer clearly keeps nothing.
     */
    private function privateUnavailable(Request $request, PrivateUnavailable $exception, string $typed): Response
    {
        $askApproval = LibraryState::NotGranted === $exception->state;
        if ($askApproval) {
            SubscriptionDraft::keep($request->getSession(), $typed, Visibility::Private);
        }

        return $this->page->render(
            $typed,
            new TranslatableMessage(
                $askApproval ? 'subscriptions.error.private_needs_approval' : 'subscriptions.error.private_unknown',
            ),
            private: true,
        );
    }
}
