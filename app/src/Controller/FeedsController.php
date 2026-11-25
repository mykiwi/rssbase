<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AtProtoUser;
use App\Subscription\FollowedFeeds;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

/**
 * "Articles", where the login leads, and the page of each feed. Opening them reads the subscriptions of the account
 * in its repository: when it does not answer, they show the feeds known at the last visit.
 */
final class FeedsController extends AbstractController
{
    #[Route('/feeds', name: 'feeds', methods: ['GET'])]
    public function index(
        FollowedFeeds $followedFeeds,
        #[MapQueryParameter]
        ?string $before = null,
        #[MapQueryParameter]
        ?string $after = null,
    ): Response {
        $subscriptions = $followedFeeds->of($this->user()->did);

        return $this->render('feeds/index.html.twig', [
            'before' => $before,
            'after' => $after,
            'unavailable' => null === $subscriptions,
            'has_subscriptions' => [] !== $subscriptions,
        ]);
    }

    /**
     * A feed that the account does not follow, or no longer, is not found: its articles are not shown.
     */
    #[Route('/feeds/{key}', name: 'feeds_show', requirements: ['key' => '[a-z2-7]{52}'], methods: ['GET'])]
    public function show(
        string $key,
        FollowedFeeds $followedFeeds,
        #[MapQueryParameter]
        ?string $before = null,
        #[MapQueryParameter]
        ?string $after = null,
    ): Response {
        $did = $this->user()->did;
        $subscriptions = $followedFeeds->of($did);
        $feed = $followedFeeds->find($did, $key) ?? throw $this->createNotFoundException(
            'The account does not follow this feed.',
        );

        return $this->render('feeds/show.html.twig', [
            'feed' => $feed,
            'before' => $before,
            'after' => $after,
            'unavailable' => null === $subscriptions,
        ]);
    }

    private function user(): AtProtoUser
    {
        $user = $this->getUser();

        return $user instanceof AtProtoUser ? $user : throw $this->createAccessDeniedException();
    }
}
