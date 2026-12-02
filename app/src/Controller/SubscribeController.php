<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\Exception\NoFeedFound;
use App\Feed\Feed;
use App\Feed\FeedAddress;
use App\Feed\FeedLocator;
use App\Security\AtProtoUser;
use App\Subscription\Subscriptions;
use App\Subscription\Visibility;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The form of "Subscriptions" that follows a feed, by its address or by the address of its site, and the choice among the
 * feeds of a site. Only an account whose provider granted the write sees the form: the others get no further. Each
 * address that the form names is opened: the lookups of an account are limited (config/packages/rate_limiter.yaml).
 */
final class SubscribeController extends AbstractController
{
    public function __construct(
        #[Target('feed_lookups')]
        private readonly RateLimiterFactoryInterface $lookups,
    ) {}

    #[Route('/subscriptions', name: 'subscriptions_subscribe', methods: ['POST'])]
    public function subscribe(
        Request $request,
        FeedLocator $locator,
        Subscriptions $subscriptions,
        SubscriptionsPage $page,
    ): Response {
        $typed = $request->request->getString('address');

        if (!$this->mayLookUp($request)) {
            return self::tooManyLookups($page, $typed);
        }

        try {
            $located = $locator->locate($typed);
        } catch (FeedTooLarge|FeedUnreachable|NoFeedFound $exception) {
            return $page->render($typed, error: self::lookupError($exception));
        }

        if (null === $located->feed) {
            return $this->render('subscriptions/choose.html.twig', [
                'typed' => trim($typed),
                'candidates' => $located->candidates,
            ]);
        }

        return $this->follow($located->feed, $typed, $subscriptions, $page);
    }

    /**
     * The chosen feed is opened again: the form could name any address.
     */
    #[Route('/subscriptions/choose', name: 'subscriptions_choose', methods: ['POST'])]
    public function choose(
        Request $request,
        FeedLocator $locator,
        Subscriptions $subscriptions,
        SubscriptionsPage $page,
    ): Response {
        $chosen = $request->request->getString('feed');

        if (!$this->mayLookUp($request)) {
            return self::tooManyLookups($page, $chosen);
        }

        try {
            $feed = $locator->open(FeedAddress::tryFrom($chosen) ?? throw new NoFeedFound('No feed was chosen.'));
        } catch (FeedTooLarge|FeedUnreachable|NoFeedFound $exception) {
            return $page->render($chosen, error: self::lookupError($exception));
        }

        return $this->follow($feed, $chosen, $subscriptions, $page);
    }

    private static function lookupError(FeedTooLarge|FeedUnreachable|NoFeedFound $exception): TranslatableMessage
    {
        return new TranslatableMessage(match ($exception::class) {
            FeedTooLarge::class => 'subscriptions.error.too_large',
            FeedUnreachable::class => 'subscriptions.error.unreachable',
            NoFeedFound::class => 'subscriptions.error.no_feed',
        });
    }

    private function follow(Feed $feed, string $typed, Subscriptions $subscriptions, SubscriptionsPage $page): Response
    {
        try {
            $followed = $subscriptions->subscribe($feed, Visibility::Public);
        } catch (WriteRefused) {
            return $page->render(
                $typed,
                error: new TranslatableMessage('subscriptions.error.write_refused'),
                status: Response::HTTP_FORBIDDEN,
                askApproval: true,
            );
        } catch (AccountNotFound|ProviderUnreachable) {
            return $page->render($typed, error: new TranslatableMessage('subscriptions.error.pds_unreachable'));
        }

        return $followed
            ? $this->redirectToRoute('subscriptions', status: Response::HTTP_SEE_OTHER)
            : $page->render($typed, error: new TranslatableMessage('subscriptions.error.already_followed'));
    }

    /**
     * @return bool false when the account looked up too many addresses: it waits, and no site is opened
     */
    private function mayLookUp(Request $request): bool
    {
        $user = $this->getUser();
        $token = $request->request->getString('_csrf_token');

        if (!$user instanceof AtProtoUser || !$user->canWrite || !$this->isCsrfTokenValid('subscribe', $token)) {
            throw $this->createAccessDeniedException();
        }

        return $this->lookups->create($user->did->value)->consume()->isAccepted();
    }

    private static function tooManyLookups(SubscriptionsPage $page, string $typed): Response
    {
        return $page->render(
            $typed,
            error: new TranslatableMessage('subscriptions.error.too_many_lookups'),
            status: Response::HTTP_TOO_MANY_REQUESTS,
        );
    }
}
