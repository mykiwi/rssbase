<?php

declare(strict_types=1);

namespace App\Controller;

use App\Article\ReadState;
use App\Repository\ArticleRepository;
use App\Repository\UnreadArticleRepository;
use App\Security\AtProtoUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * The page of an article, which marks it as read. "Previous" and "Next" follow the list that the reader comes from:
 * the unread articles, or the feed that "from" names. An article of a feed that the account does not follow, or no
 * longer, is not found.
 */
final class ArticleController extends AbstractController
{
    private const string ID = '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}';

    #[Route('/articles/{id}', name: 'article_show', requirements: ['id' => self::ID], methods: ['GET'])]
    public function show(
        Uuid $id,
        ArticleRepository $articles,
        UnreadArticleRepository $unread,
        ReadState $readState,
        #[MapQueryParameter]
        ?string $from = null,
    ): Response {
        $did = $this->user()->did;
        $article = $articles->findReadable($did, $id) ?? throw $this->createNotFoundException(
            'No such article to read.',
        );
        $readState->open($did, $id);
        $from = $from === $article->line->feed->key ? $from : null;
        $place = $article->line->place;

        return $this->render('article/show.html.twig', [
            'article' => $article,
            'from' => $from,
            'previous' =>
                (null === $from
                    ? $unread->findLines($did, before: null, after: $place, limit: 1)
                    : $articles->findLines($did, $from, before: null, after: $place, limit: 1))[0] ?? null,
            'next' =>
                (null === $from
                    ? $unread->findLines($did, before: $place, after: null, limit: 1)
                    : $articles->findLines($did, $from, before: $place, after: null, limit: 1))[0] ?? null,
        ]);
    }

    /**
     * The original of the article, on its site, which marks it as read. The address comes from the article, never
     * from the request.
     */
    #[Route('/articles/{id}/original', name: 'article_original', requirements: ['id' => self::ID], methods: ['GET'])]
    public function original(Uuid $id, ArticleRepository $articles, ReadState $readState): RedirectResponse
    {
        $did = $this->user()->did;
        $url = $articles->findReadable($did, $id)?->line->url ?? throw $this->createNotFoundException(
            'No such article to read on its site.',
        );
        $readState->open($did, $id);

        return $this->redirect($url);
    }

    private function user(): AtProtoUser
    {
        $user = $this->getUser();

        return $user instanceof AtProtoUser ? $user : throw $this->createAccessDeniedException();
    }
}
