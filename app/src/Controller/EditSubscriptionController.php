<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Security\AtProtoUser;
use App\Subscription\Edit;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\FollowedFeeds;
use App\Subscription\Place;
use App\Subscription\PrivateNotice;
use App\Subscription\RemovedFeed;
use App\Subscription\Subscription;
use App\Subscription\SubscriptionEdit;
use App\Subscription\Subscriptions;
use App\Subscription\Visibility;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The screen "Edit" of a subscription: its title, its categories, its visibility, and "Unsubscribe". Nothing is written
 * before "Save". Making a subscription public shows first what becomes public: its address and its categories.
 */
final class EditSubscriptionController extends AbstractController
{
    public const string CSRF = 'subscription_edit';

    public function __construct(
        private readonly FollowedFeeds $followedFeeds,
        private readonly EditForm $form,
    ) {}

    #[Route('/feeds/{key}/edit', name: 'feeds_edit', requirements: ['key' => '[a-z2-7]{52}'], methods: ['GET'])]
    public function show(string $key): Response
    {
        $subscriptions = $this->followedFeeds->of($this->user()->did);
        if (null === $subscriptions) {
            return $this->form->unavailable();
        }

        return $this->form->render(self::find($subscriptions, $key), $subscriptions);
    }

    #[Route('/feeds/{key}/edit', name: 'feeds_update', requirements: ['key' => '[a-z2-7]{52}'], methods: ['POST'])]
    public function update(Request $request, string $key, SubscriptionEdit $edits): Response
    {
        $this->checkWrite($request);
        $subscriptions = $this->followedFeeds->of($this->user()->did);
        if (null === $subscriptions) {
            return $this->form->unavailable();
        }

        $subscription = self::find($subscriptions, $key);
        $edit = $this->form->read($request, $subscriptions);
        if ($edit instanceof TranslatableMessage) {
            return $this->form->render($subscription, $subscriptions, $request, $edit);
        }

        $publishes = Visibility::Public === $edit->visibility && $subscription->copies->place()->isPrivate();
        if ($publishes && !$request->request->getBoolean('confirmed')) {
            return $this->form->render($subscription, $subscriptions, $request, confirm: $edit);
        }

        try {
            $place = $edits->apply($subscription, $edit);
        } catch (AccountNotFound|PrivateUnavailable|ProviderUnreachable|SpaceRefused|WriteRefused $exception) {
            return $this->form->render($subscription, $subscriptions, $request, EditForm::failure($exception));
        }

        if (Place::Local === $place) {
            $this->addFlash(PrivateNotice::FLASH, PrivateNotice::KEPT_LOCALLY);
        }

        return $this->redirectToRoute('feeds_show', ['key' => $key], Response::HTTP_SEE_OTHER);
    }

    /**
     * Unsubscribes, then shows "Subscriptions" with the message and its "Undo", as a line of the list does.
     */
    #[Route(
        '/feeds/{key}/unsubscribe',
        name: 'feeds_unsubscribe',
        requirements: ['key' => '[a-z2-7]{52}'],
        methods: ['POST'],
    )]
    public function unsubscribe(Request $request, string $key, Subscriptions $all): Response
    {
        $this->checkWrite($request);
        $subscriptions = $this->followedFeeds->of($this->user()->did);
        if (null === $subscriptions) {
            return $this->form->unavailable();
        }

        $subscription = self::find($subscriptions, $key);
        try {
            $all->unsubscribe($subscription);
        } catch (AccountNotFound|ProviderUnreachable|SpaceRefused|WriteRefused $exception) {
            return $this->form->render($subscription, $subscriptions, error: EditForm::failure($exception));
        }

        $this->addFlash(RemovedFeed::FLASH, RemovedFeed::of($subscription));

        return $this->redirectToRoute('subscriptions', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * @param list<Subscription> $subscriptions
     */
    private static function find(array $subscriptions, string $key): Subscription
    {
        return (
            array_find(
                $subscriptions,
                static fn(Subscription $subscription): bool => $subscription->key() === $key,
            ) ?? throw new NotFoundHttpException('The account does not follow this feed.')
        );
    }

    private function checkWrite(Request $request): void
    {
        if (
            !$this->user()->canWrite
            || !$this->isCsrfTokenValid(self::CSRF, $request->request->getString('_csrf_token'))
        ) {
            throw $this->createAccessDeniedException();
        }
    }

    private function user(): AtProtoUser
    {
        $user = $this->getUser();

        return $user instanceof AtProtoUser ? $user : throw $this->createAccessDeniedException();
    }
}
