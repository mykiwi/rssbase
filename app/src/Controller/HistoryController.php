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
 * "History": the articles that the account read, the last read first, among the feeds that it follows. Opening it
 * reads the subscriptions of the account, as "Articles" does.
 */
final class HistoryController extends AbstractController
{
    #[Route('/history', name: 'history', methods: ['GET'])]
    public function index(
        FollowedFeeds $followedFeeds,
        #[MapQueryParameter]
        ?string $before = null,
        #[MapQueryParameter]
        ?string $after = null,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof AtProtoUser) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('history/index.html.twig', [
            'before' => $before,
            'after' => $after,
            'unavailable' => null === $followedFeeds->of($user->did),
        ]);
    }
}
