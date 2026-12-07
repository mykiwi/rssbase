<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\AccountFeedCategoryRepository;
use App\Security\AtProtoUser;
use App\Subscription\CategoryName;
use App\Subscription\FollowedFeeds;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The unread articles of one category of the account. Its name in the address may have any case: the page finds the
 * category by its folded form.
 */
final class CategoriesController extends AbstractController
{
    #[Route('/categories/{name}', name: 'categories_show', requirements: ['name' => '.+'], methods: ['GET'])]
    public function show(
        string $name,
        FollowedFeeds $followedFeeds,
        AccountFeedCategoryRepository $categories,
        #[MapQueryParameter]
        ?string $before = null,
        #[MapQueryParameter]
        ?string $after = null,
    ): Response {
        $did = $this->user()->did;
        $subscriptions = $followedFeeds->of($did);
        $folded = CategoryName::fold($name);
        $display = $categories->nameOf($did, $folded) ?? throw $this->createNotFoundException(
            'No feed of the account has this category.',
        );

        return $this->render('categories/show.html.twig', [
            'name' => $display,
            'folded' => $folded,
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
