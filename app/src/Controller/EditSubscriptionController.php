<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Repository\FeedReadingRepository;
use App\Subscription\Edit;
use App\Subscription\Exception\OldAddressKept;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\FollowedFeeds;
use App\Subscription\Place;
use App\Subscription\PrivateNotice;
use App\Subscription\Subscription;
use App\Subscription\SubscriptionEdit;
use App\Subscription\Visibility;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The screen "Edit" of a subscription: its title, its address, its categories and its visibility. Nothing is written
 * before "Save". Making a subscription public shows first what becomes public: its address and its categories.
 */
final class EditSubscriptionController extends AbstractController
{
    use EditsAsTheUser;

    public const string CSRF = 'subscription_edit';

    public function __construct(
        private readonly FollowedFeeds $followedFeeds,
        private readonly EditForm $form,
        private readonly EditAddress $address,
        private readonly SubscriptionEdit $edits,
        private readonly FeedReadingRepository $readings,
    ) {}

    #[Route('/feeds/{key}/edit', name: 'feeds_edit', requirements: ['key' => '[a-z2-7]{52}'], methods: ['GET'])]
    public function show(string $key): Response
    {
        $subscriptions = $this->followedFeeds->of($this->user()->did);
        if (null === $subscriptions) {
            return $this->form->unavailable();
        }

        return $this->form->render($this->find($subscriptions, $key), $subscriptions);
    }

    /**
     * "Use": the form with the new address that the search of the site of the feed found, read on the feed, never in
     * the request. Without one, the form keeps the address of the subscription.
     */
    #[Route(
        '/feeds/{key}/edit/suggestion',
        name: 'feeds_edit_suggestion',
        requirements: ['key' => '[a-z2-7]{52}'],
        methods: ['GET'],
    )]
    public function suggestion(string $key): Response
    {
        $subscriptions = $this->followedFeeds->of($this->user()->did);
        if (null === $subscriptions) {
            return $this->form->unavailable();
        }

        $subscription = $this->find($subscriptions, $key);

        return $this->form->suggest(
            $subscription,
            $subscriptions,
            $this->readings->findFailing($key)->suggestion ?? $subscription->feed,
        );
    }

    #[Route('/feeds/{key}/edit', name: 'feeds_update', requirements: ['key' => '[a-z2-7]{52}'], methods: ['POST'])]
    public function update(Request $request, string $key): Response
    {
        return $this->edit($request, $key, $this->address->typed(...));
    }

    /**
     * The feed chosen among those of the site of a new address.
     */
    #[Route(
        '/feeds/{key}/edit/choose',
        name: 'feeds_update_choose',
        requirements: ['key' => '[a-z2-7]{52}'],
        methods: ['POST'],
    )]
    public function choose(Request $request, string $key): Response
    {
        return $this->edit($request, $key, $this->address->chosen(...));
    }

    /**
     * @param \Closure(Request, Subscription, list<Subscription>, Edit): (Edit|Response) $address the changes at the
     *                                                                                      address of the form
     */
    private function edit(Request $request, string $key, \Closure $address): Response
    {
        $this->checkWrite($request);
        $subscriptions = $this->followedFeeds->of($this->user()->did);
        if (null === $subscriptions) {
            return $this->form->unavailable();
        }

        $subscription = $this->find($subscriptions, $key);
        $edit = $this->form->read($request, $subscriptions);
        if (!$edit instanceof Edit) {
            return $this->form->render($subscription, $subscriptions, $request, $edit);
        }

        $edit = $address($request, $subscription, $subscriptions, $edit);
        if ($edit instanceof Response) {
            return $edit;
        }

        $publishes = Visibility::Public === $edit->visibility && $subscription->copies->place()->isPrivate();
        if ($publishes && !$request->request->getBoolean('confirmed')) {
            return $this->form->render($subscription, $subscriptions, $request, confirm: $edit);
        }

        try {
            $place = $this->edits->apply($subscription, $edit);
        } catch (AccountNotFound|PrivateUnavailable|ProviderUnreachable|SpaceRefused|WriteRefused $exception) {
            return $this->form->render($subscription, $subscriptions, $request, EditForm::failure($exception));
        } catch (OldAddressKept) {
            $place = null;
            $this->addFlash(PrivateNotice::FLASH, PrivateNotice::OLD_ADDRESS_KEPT);
        }

        if (Place::Local === $place) {
            $this->addFlash(PrivateNotice::FLASH, PrivateNotice::KEPT_LOCALLY);
        }

        return $this->redirectToRoute(
            'feeds_show',
            ['key' => $edit->feed?->address->recordKey() ?? $key],
            Response::HTTP_SEE_OTHER,
        );
    }
}
