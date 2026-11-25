<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ArticleRepository;
use App\Security\AtProtoUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * The page of an article. "Previous" and "Next" follow the list that the reader comes from: all the feeds, or the
 * feed that "from" names. An article of a feed that the account does not follow, or no longer, is not found.
 */
final class ArticleController extends AbstractController
{
    #[Route(
        '/articles/{id}',
        name: 'article_show',
        requirements: ['id' => '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}'],
        methods: ['GET'],
    )]
    public function show(Uuid $id, ArticleRepository $articles, #[MapQueryParameter] ?string $from = null): Response
    {
        $user = $this->getUser();
        if (!$user instanceof AtProtoUser) {
            throw $this->createAccessDeniedException();
        }

        $article = $articles->findReadable($user->did, $id) ?? throw $this->createNotFoundException(
            'No such article to read.',
        );
        $from = $from === $article->line->feed->key ? $from : null;
        $place = $article->line->place;

        return $this->render('article/show.html.twig', [
            'article' => $article,
            'from' => $from,
            'previous' => $articles->findLines($user->did, $from, before: null, after: $place, limit: 1)[0] ?? null,
            'next' => $articles->findLines($user->did, $from, before: $place, after: null, limit: 1)[0] ?? null,
        ]);
    }
}
