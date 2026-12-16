<?php

declare(strict_types=1);

namespace App\Controller;

use App\Article\ListPaths;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\Exception\NoFeedFound;
use App\Feed\FeedAddress;
use App\Feed\FeedLocator;
use App\Security\AtProtoUser;
use App\Subscription\Visibility;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The form of "Subscriptions": an address, which RssBase opens to find the feed, then the subscription, public or
 * private. A failure renders the page again with what the user typed and chose.
 */
final class SubscribeController extends AbstractController
{
    public function __construct(
        #[Target('feed_lookups')]
        private readonly RateLimiterFactoryInterface $lookups,
        private readonly SubscriptionsPage $page,
        private readonly FollowFeed $follow,
    ) {}

    #[Route('/subscriptions', name: 'subscriptions_subscribe', methods: ['POST'])]
    public function subscribe(Request $request, FeedLocator $locator): Response
    {
        $typed = $request->request->getString('address');
        $visibility = self::visibilityOf($request);

        if (!$this->mayLookUp($request)) {
            return $this->tooManyLookups($typed, $visibility);
        }

        try {
            $located = $locator->locate($typed);
        } catch (FeedTooLarge|FeedUnreachable|NoFeedFound $exception) {
            return $this->page->render($typed, self::lookupError($exception), private: self::isPrivate($visibility));
        }

        if (null === $located->feed) {
            return $this->render('subscriptions/choose.html.twig', [
                'typed' => trim($typed),
                'candidates' => $located->candidates,
                'private' => self::isPrivate($visibility),
            ]);
        }

        return ($this->follow)($request, $located->feed, $typed, $visibility);
    }

    /**
     * The chosen feed is opened again: the form could name any address. "back" names the list of articles that
     * "Subscribe" of a line came from, which the form leads back to, and "article" the article of that line.
     */
    #[Route('/subscriptions/choose', name: 'subscriptions_choose', methods: ['POST'])]
    public function choose(Request $request, FeedLocator $locator, ListPaths $paths): Response
    {
        $chosen = $request->request->getString('feed');
        $visibility = self::visibilityOf($request);

        if (!$this->mayLookUp($request)) {
            return $this->tooManyLookups($chosen, $visibility);
        }

        try {
            $feed = $locator->open(FeedAddress::tryFrom($chosen) ?? throw new NoFeedFound('No feed was chosen.'));
        } catch (FeedTooLarge|FeedUnreachable|NoFeedFound $exception) {
            return $this->page->render($chosen, self::lookupError($exception), private: self::isPrivate($visibility));
        }

        return ($this->follow)(
            $request,
            $feed,
            $chosen,
            $visibility,
            $paths->returnTo($request->request->getString('back'), $request->request->getString('article')),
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

    private function tooManyLookups(string $typed, Visibility $visibility): Response
    {
        return $this->page->render(
            $typed,
            new TranslatableMessage('subscriptions.error.too_many_lookups'),
            Response::HTTP_TOO_MANY_REQUESTS,
            private: self::isPrivate($visibility),
        );
    }

    private static function visibilityOf(Request $request): Visibility
    {
        return $request->request->getBoolean('private') ? Visibility::Private : Visibility::Public;
    }

    private static function isPrivate(Visibility $visibility): bool
    {
        return Visibility::Private === $visibility;
    }
}
