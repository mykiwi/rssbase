<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Subscription\FollowedFeeds;
use App\Subscription\RemovedFeed;
use App\Subscription\Subscriptions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * "Unsubscribe" on the screen "Edit": then "Subscriptions" shows the message and its "Undo", as a line of the list
 * does.
 */
final class UnsubscribeController extends AbstractController
{
    use EditsAsTheUser;

    #[Route(
        '/feeds/{key}/unsubscribe',
        name: 'feeds_unsubscribe',
        requirements: ['key' => '[a-z2-7]{52}'],
        methods: ['POST'],
    )]
    public function __invoke(
        Request $request,
        string $key,
        FollowedFeeds $followedFeeds,
        Subscriptions $all,
        EditForm $form,
    ): Response {
        $this->checkWrite($request);
        $subscriptions = $followedFeeds->of($this->user()->did);
        if (null === $subscriptions) {
            return $form->unavailable();
        }

        $subscription = $this->find($subscriptions, $key);
        try {
            $all->unsubscribe($subscription);
        } catch (AccountNotFound|ProviderUnreachable|SpaceRefused|WriteRefused $exception) {
            return $form->render($subscription, $subscriptions, error: EditForm::failure($exception));
        }

        $this->addFlash(RemovedFeed::FLASH, RemovedFeed::of($subscription));

        return $this->redirectToRoute('subscriptions', status: Response::HTTP_SEE_OTHER);
    }
}
