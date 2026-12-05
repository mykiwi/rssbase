<?php

declare(strict_types=1);

namespace App\Controller;

use App\Article\Shelf;
use App\Security\AtProtoUser;
use App\Subscription\FollowedFeeds;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

/**
 * "Favorites" and "Read later": the articles that the account keeps on each shelf, the most recent first, among the
 * feeds that it follows. Opening them reads the subscriptions of the account, as "Articles" does.
 */
final class ShelvesController extends AbstractController
{
    #[Route('/favorites', name: 'favorites', defaults: ['shelf' => 'favorites'], methods: ['GET'])]
    #[Route('/later', name: 'later', defaults: ['shelf' => 'later'], methods: ['GET'])]
    public function index(
        Shelf $shelf,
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

        return $this->render('shelves/index.html.twig', [
            'shelf' => $shelf,
            'before' => $before,
            'after' => $after,
            'unavailable' => null === $followedFeeds->of($user->did),
        ]);
    }
}
